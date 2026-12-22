<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Cache\Repository;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use ITHilbert\Alerts\Tests\Fakes\KaputterCacheStore;
use ITHilbert\Alerts\Tests\TestCase;
use ITHilbert\Alerts\Tests\VersandHilfen;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

/** versand-nach-antwort AK4–AK10 (#4620): Gescheiterte Meldungen werden abgelegt und nachgeholt. */
final class NachversandTest extends TestCase
{
    use VersandHilfen;

    private ?string $cachePfad = null;

    private string $zeitzone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zeitzone = date_default_timezone_get();
        $this->kanalEinrichten();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->zeitzone);
        if ($this->cachePfad !== null) {
            (new Filesystem)->deleteDirectory($this->cachePfad);
        }

        parent::tearDown();
    }

    private function um(string $zeit): void
    {
        $this->travelTo(CarbonImmutable::parse($zeit));
    }

    private function betrifft(string $schluessel): \Closure
    {
        return static fn (Email $mail): bool => str_ends_with((string) $mail->getSubject(), 'Titel '.$schluessel);
    }

    private function schedulerEintrag(): Event
    {
        $treffer = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            static fn (Event $e): bool => str_contains((string) $e->command, 'alerts:nachversand'),
        ));
        $this->assertCount(1, $treffer, 'alerts:nachversand soll genau einmal im Scheduler stehen.');

        return $treffer[0];
    }

    private function cacheStoeren(): void
    {
        $this->app['cache']->extend('kaputt', static fn (): Repository => new Repository(new KaputterCacheStore));
        config(['cache.stores.kaputt' => ['driver' => 'kaputt'], 'alerts.drosselung.store' => 'kaputt']);
    }

    /** Neuer APP_KEY wie nach einem Deploy: Dienste mit dem alten Schlüssel werden verworfen, der Cache bleibt. */
    private function neuerAppKey(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
        foreach (['encrypter', ...array_keys($this->app->getBindings())] as $dienst) {
            if ($dienst === 'encrypter' || str_starts_with($dienst, 'ITHilbert\\Alerts\\')) {
                $this->app->forgetInstance($dienst);
            }
        }
    }

    // ── AK4 ──────────────────────────────────────────────────────────────────

    // AK4: Zeitzone ungleich UTC, damit ein als UTC abgelegter Zeitpunkt auffällt
    public function test_ak4_nachversand_verschickt_die_meldung_unveraendert(): void
    {
        date_default_timezone_set('Europe/Berlin');
        config(['alerts.channels' => 'mail,telegram']);
        $this->um('2026-10-20 12:00:00');
        $this->get('/melden');
        $this->get('/melden');
        $this->get('/melden');

        $this->um('2026-10-21 13:00:00');
        $this->kanalStoeren();
        $this->telegramStoert();
        $this->get('/melden')->assertOk();
        $this->assertCount(2, $this->kanal->versuche);

        $this->um('2026-10-22 08:30:00');
        $this->kanalReparieren();
        $this->telegram = static fn (): mixed => Http::response(['ok' => true, 'result' => []], 200);
        $this->assertSame(0, $this->nachversand());

        $this->assertCount(3, $this->kanal->versuche);
        [, $gescheitert, $nachgeholt] = $this->kanal->versuche;
        $this->assertSame($gescheitert->getSubject(), $nachgeholt->getSubject());
        $this->assertSame($gescheitert->getHtmlBody(), $nachgeholt->getHtmlBody());
        $this->assertSame($gescheitert->getTextBody(), $nachgeholt->getTextBody());
        $this->assertSame($this->telegramNutzlast(1), $this->telegramNutzlast(2));

        $mail = $this->mail(1, 'schaltbar');
        $text = $this->mailText($mail);
        foreach (['21.10.2026 13:00:00', '2× seit letzter Meldung', 'http://localhost/melden', 'Auftrag: A-4711'] as $teil) {
            $this->assertStringContainsString($teil, $text);
        }
        $this->freigabeLinkAus($this->mailRoh($mail));
    }

    // ── AK5 ──────────────────────────────────────────────────────────────────

    // AK5
    public function test_ak5_gescheiterte_meldung_bleibt_erhalten_und_gesperrt_die_antwort_unveraendert(): void
    {
        $gesund = $this->get('/melden?key=vorher');
        $this->kanalStoeren();

        $gestoert = $this->get('/melden?key=eins');
        $this->assertSame($gesund->getStatusCode(), $gestoert->getStatusCode());
        $this->assertSame($gesund->getContent(), $gestoert->getContent());
        $this->assertCount(2, $this->kanal->versuche);

        $this->get('/melden?key=eins');
        $this->assertCount(2, $this->kanal->versuche, 'Die Sperre bleibt trotz gescheitertem Versand gesetzt.');

        $this->kanalReparieren();
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['vorher', 'eins'], $this->zugestellt());
    }

    // AK5
    public function test_ak5_ein_erfolgreicher_kanal_gilt_als_zugestellt(): void
    {
        config(['alerts.channels' => 'mail,telegram']);
        $this->scheitern('nur.mail.kaputt');
        $this->assertCount(1, $this->telegramAnfragen());

        $this->telegramStoert();
        $this->scheitern('beide.kaputt');

        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['beide.kaputt'], $this->zugestellt());
    }

    // AK5: ungültiges UTF-8 (z. B. Binärdaten in einer Datenbankmeldung) darf die Ablage nicht verhindern
    public function test_ak5_meldung_mit_ungueltigem_utf8_geht_nicht_verloren(): void
    {
        $this->kanalStoeren();
        $this->meldeException($this->ausnahme("Wert \xB1\x31 ungültig"));
        $this->assertCount(1, $this->kanal->versuche);
        $this->kanalReparieren();

        $this->assertSame(0, $this->nachversand());
        $this->assertCount(1, $this->zugestellt());
        $this->assertStringContainsString('RuntimeException', $this->zugestellt()[0]);
    }

    // ── AK6 ──────────────────────────────────────────────────────────────────

    // AK6
    public function test_ak6_aelteste_zuerst_und_jede_genau_einmal(): void
    {
        foreach (['c' => '12:00', 'a' => '12:01', 'b' => '12:02'] as $schluessel => $zeit) {
            $this->um('2026-10-20 '.$zeit);
            $this->scheitern($schluessel);
        }

        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['c', 'a', 'b'], $this->zugestellt());

        $this->assertSame(0, $this->nachversand());
        $this->assertCount(3, $this->zugestellt(), 'Der zweite Lauf darf nichts mehr verschicken.');
    }

    // AK6
    public function test_ak6_scheitert_eine_bleibt_sie_und_der_rest_wartet(): void
    {
        foreach (['a' => '12:00', 'b' => '12:01', 'c' => '12:02'] as $schluessel => $zeit) {
            $this->um('2026-10-20 '.$zeit);
            $this->scheitern($schluessel);
        }
        $this->kanalStoeren($this->betrifft('b'));

        $this->assertSame(1, $this->nachversand());
        $this->assertSame(['a'], $this->zugestellt());
        $this->assertCount(3 + 2, $this->kanal->versuche, 'Nach dem Fehlschlag darf „c“ nicht versucht werden.');

        $this->kanalReparieren();
        $this->travel(11)->minutes(); // Wartezeit nach dem gescheiterten Nachversand
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['a', 'b', 'c'], $this->zugestellt());
    }

    // AK6: echte Gleichzeitigkeit zweier Prozesse fehlt; hier startet der zweite Lauf mitten im Versand des ersten
    public function test_ak6_zweiter_lauf_waehrend_des_versands_verschickt_nichts_doppelt_angenaehert(): void
    {
        $this->scheitern('a', 'b');
        $verschachtelt = false;
        $this->kanal->beimVersand = function () use (&$verschachtelt): void {
            if (! $verschachtelt) {
                $verschachtelt = true;
                $this->nachversand();
            }
        };

        $this->nachversand();

        $this->assertTrue($verschachtelt);
        $zugestellt = $this->zugestellt();
        sort($zugestellt);
        $this->assertSame(['a', 'b'], $zugestellt);
    }

    // AK6
    public function test_ak6_scheduler_alle_fuenf_minuten_nur_wenn_etwas_abgelegt_ist(): void
    {
        $eintrag = $this->schedulerEintrag();
        $this->assertSame('*/5 * * * *', $eintrag->expression);
        $this->assertFalse($eintrag->filtersPass($this->app));

        $this->scheitern('a');
        $this->assertTrue($eintrag->filtersPass($this->app));

        $this->nachversand();
        $this->assertFalse($eintrag->filtersPass($this->app));
    }

    // AK6: ohne Cron; auch das Nachholen hält den Besucher nicht auf
    public function test_ak6_naechste_erfolgreiche_meldung_holt_abgelegtes_nach(): void
    {
        $this->scheitern('alt');

        $abschliessen = $this->antworte('/melden?key=neu');
        $this->assertSame([], $this->zugestellt());
        $abschliessen();

        $this->assertSame(['neu', 'alt'], $this->zugestellt());
        $this->assertSame(0, $this->nachversand());
        $this->assertCount(2, $this->zugestellt());
    }

    // AK6: scheitert das Nachholen, bleibt das Abgelegte erhalten und die neue Meldung gilt als zugestellt
    public function test_ak6_gescheitertes_nachholen_verliert_nichts(): void
    {
        $this->scheitern('alt');
        $this->kanalStoeren($this->betrifft('alt'));

        $this->melde('neu');
        $this->assertSame(['neu'], $this->zugestellt());
        $this->assertCount(3, $this->kanal->versuche, 'Das Nachholen soll versucht worden sein.');

        $this->kanalReparieren();
        $this->travel(11)->minutes(); // Wartezeit nach dem gescheiterten Nachversand
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['neu', 'alt'], $this->zugestellt());
    }

    // ── AK7 ──────────────────────────────────────────────────────────────────

    // AK7: die Frist zählt ab dem Vorfall, ein gescheiterter Nachversand verlängert sie nicht
    public function test_ak7_nach_drei_tagen_verfaellt_die_meldung(): void
    {
        $this->scheitern('verfallen');
        $this->um('2026-10-20 12:02:00');
        $this->scheitern('knapp');

        $this->um('2026-10-22 12:00:00');
        $this->kanalStoeren();
        $this->assertSame(1, $this->nachversand());
        $this->kanalReparieren();

        $this->um('2026-10-23 12:01:00');
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['knapp'], $this->zugestellt());
        $this->assertFalse($this->schedulerEintrag()->filtersPass($this->app));
    }

    // AK7
    public function test_ak7_die_einundfuenfzigste_meldung_wird_nur_geloggt(): void
    {
        $schluessel = array_map(static fn (int $i): string => sprintf('nr-%02d', $i), range(1, 51));
        $this->scheitern(...$schluessel);

        $warnungen = implode("\n", $this->eigeneWarnungen());
        $this->assertStringContainsString('nr-51', $warnungen);
        $this->assertStringNotContainsString('nr-50', $warnungen);

        $this->assertSame(0, $this->nachversand());
        $this->assertSame(array_slice($schluessel, 0, 50), $this->zugestellt());
    }

    // AK7: Verfallenes belegt keinen der 50 Plätze
    public function test_ak7_verfallene_meldungen_machen_platz(): void
    {
        $this->scheitern(...array_map(static fn (int $i): string => 'alt-'.$i, range(1, 50)));
        $this->um('2026-10-23 12:01:00');
        $this->scheitern('neu');

        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['neu'], $this->zugestellt());
    }

    // AK7
    public function test_ak7_im_cache_steht_kein_klartext(): void
    {
        $this->cachePfad = sys_get_temp_dir().'/alerts-ablage-'.bin2hex(random_bytes(6));
        config([
            'cache.stores.ablage' => ['driver' => 'file', 'path' => $this->cachePfad],
            'alerts.drosselung.store' => 'ablage',
        ]);
        $inhalt = fn (): string => implode("\n", array_map(
            static fn ($datei): string => $datei->getContents(),
            (new Filesystem)->allFiles((string) $this->cachePfad),
        ));

        $this->get('/melden?key=k1')->assertOk();
        $ohneAblage = strlen($inhalt());
        $this->kanalStoeren();
        $this->get('/melden?key=k2')->assertOk();
        $this->kanalReparieren();

        // Gegenprobe: Die Ablage liegt in diesen Dateien (deutlich mehr als eine weitere Sperre).
        $this->assertGreaterThan($ohneAblage + 300, strlen($inhalt()));
        foreach (['Titel', 'Fehlertext', 'A-4711', 'Auftrag', 'melden', 'localhost', 'signature'] as $klartext) {
            $this->assertStringNotContainsString($klartext, $inhalt());
        }

        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['k1', 'k2'], $this->zugestellt());
    }

    // ── AK8 ──────────────────────────────────────────────────────────────────

    // AK8
    public function test_ak8_gestoerter_cache_bricht_weder_anfrage_noch_befehl_ab(): void
    {
        $this->cacheStoeren();
        $this->kanalStoeren();

        $this->get('/melden')->assertOk()->assertSee('ok');
        $this->assertCount(1, $this->kanal->versuche);
        $this->assertNotSame([], $this->eigeneWarnungen(), 'Die gescheiterte Ablage soll im Log stehen.');

        $this->logs = [];
        $this->assertSame(1, $this->nachversand());
        $this->assertNotSame([], $this->eigeneWarnungen(), 'Der Befehl soll die Störung loggen.');

        $this->schedulerEintrag()->filtersPass($this->app); // darf nicht werfen, sonst fällt der ganze Scheduler-Lauf aus
    }

    // AK8
    public function test_ak8_unlesbare_eintraege_werden_verworfen_die_uebrigen_verschickt(): void
    {
        $this->scheitern('alter.key');
        $this->neuerAppKey();
        $this->logs = [];
        $this->scheitern('neuer.key');

        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['neuer.key'], $this->zugestellt());
        $this->assertNotSame([], $this->eigeneWarnungen());

        $this->logs = [];
        $this->assertSame(0, $this->nachversand());
        $this->assertSame([], $this->eigeneWarnungen(), 'Der unlesbare Eintrag soll weg sein.');
    }

    // ── AK9 ──────────────────────────────────────────────────────────────────

    // AK9
    public function test_ak9_stoerung_beim_nachversand_loest_keine_meldung_aus(): void
    {
        $this->scheitern('a');
        $this->kanal->beimVersand = static function (): never {
            Log::critical('Kritisch beim Nachversand');
            report(new RuntimeException('Fehler beim Nachversand'));
            throw new TransportException('SMTP nicht erreichbar');
        };

        $this->assertSame(1, $this->nachversand());
        $this->assertStringContainsString('Kritisch beim Nachversand', $this->logText());

        $this->kanalReparieren();
        $this->travel(11)->minutes(); // Wartezeit nach dem gescheiterten Nachversand
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['a'], $this->zugestellt());

        // Gegenprobe: außerhalb des Nachversands löst derselbe Log-Eintrag eine Meldung aus.
        Log::critical('Kritisch beim Nachversand');
        $this->assertCount(2, $this->zugestellt());
    }

    // ── AK10 ─────────────────────────────────────────────────────────────────

    // AK10
    public function test_ak10_abgeschaltet_verschickt_der_nachversand_nichts(): void
    {
        $this->scheitern('a');
        config(['alerts.enabled' => false]);

        $this->assertSame(0, $this->nachversand());
        $this->assertCount(1, $this->kanal->versuche, 'Abgeschaltet darf nichts versucht werden.');

        config(['alerts.enabled' => true]);
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['a'], $this->zugestellt());
    }
}
