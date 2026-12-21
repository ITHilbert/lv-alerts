<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Cache\Repository;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use ITHilbert\Alerts\Tests\Fakes\KaputterCacheStore;
use ITHilbert\Alerts\Tests\LadeKonfig;
use ITHilbert\Alerts\Tests\SammelmailHilfen;
use ITHilbert\Alerts\Tests\TestCase;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\SentMessage;

/** 404-sammelmail (#4450): Tagessammlung, Befehl, Zeitplan, keine Häufung, Betrieb und Datenschutz (AK1–AK10, AK16–AK18). */
final class Http404SammelmailTest extends TestCase
{
    use LadeKonfig;
    use SammelmailHilfen;

    private const IP = '203.0.113.57';

    /** @param Application $app */
    protected function uhrzeitHalbAcht($app): void
    {
        $app['config']->set('alerts.erfassung.http_404_sammelmail.uhrzeit', '07:30');
    }

    private function kaputtenCacheEinrichten(): void
    {
        $this->app['cache']->extend('kaputt', static fn (): Repository => new Repository(new KaputterCacheStore));
        config(['cache.stores.kaputt' => ['driver' => 'kaputt'], 'alerts.drosselung.store' => 'kaputt']);
    }

    /** @return list<SentMessage> */
    private function haeufungsMails(): array
    {
        return array_values(array_filter($this->mails(), fn (SentMessage $m): bool => str_contains($this->mailText($m), 'Häufung von 404')));
    }

    private function sammelEvent(): ?Event
    {
        foreach ($this->app->make(Schedule::class)->events() as $event) {
            if (str_contains((string) $event->command, 'alerts:404-sammelmail')) {
                return $event;
            }
        }

        return null;
    }

    // ── A. Sammelmail ────────────────────────────────────────────────────────

    // AK1
    public function test_waehrend_der_anfragen_keine_meldung_danach_genau_eine_mail_mit_allen_pfaden(): void
    {
        $this->toterLink('/leistungen/alt');
        $this->nichtGefunden('/ohne-referer', ip: '198.51.100.7');
        $this->nichtGefunden('/von-google', 'https://www.google.com/search', '198.51.100.8');
        $this->toterLink('/leistungen/alt', '198.51.100.9');
        $this->assertKeineMeldung();

        $this->sammelmailVersenden();

        $this->assertCount(1, $this->mails());
        $this->sammelmail();
        $this->assertCount(1, $this->telegramAnfragen(), 'Sammelmail geht auch an die übrigen Kanäle der Quelle 404 (nur Kopfzeile).');
        $text = $this->sammelText();
        foreach (['/leistungen/alt', '/ohne-referer', '/von-google'] as $pfad) {
            $this->assertPfadEinmal($text, $pfad);
        }
    }

    // AK1 – nur der Tag der Sammlung, nicht andere Tage
    public function test_sammelmail_enthaelt_nur_die_404_des_gewaehlten_tages(): void
    {
        $this->toterLink('/heute-kaputt');
        $this->travel(1)->days();
        $this->toterLink('/morgen-kaputt');

        $this->sammelmailVersenden('2026-10-20');

        $text = $this->sammelText();
        $this->assertPfadEinmal($text, '/heute-kaputt');
        $this->assertPfadFehlt($text, '/morgen-kaputt');
    }

    // AK2
    public function test_je_pfad_anzahl_und_referer_ohne_query_string_bzw_kein_referer(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->nichtGefunden('/sieben', 'http://localhost/start?token=GEHEIM-QUERY');
        }
        for ($i = 0; $i < 4; $i++) {
            $this->nichtGefunden('/vier');
        }

        $this->sammelmailVersenden();

        $eigene = $this->abschnittEigene();
        $weitere = $this->abschnittWeitere();
        $this->assertMatchesRegularExpression('/(?<![\d.:])7(?![\d.:])/', $eigene, 'Anzahl 7 fehlt bei /sieben.');
        $this->assertMatchesRegularExpression('/(?<![\d.:])4(?![\d.:])/', $weitere, 'Anzahl 4 fehlt bei /vier.');
        $this->assertStringContainsString('http://localhost/start', $eigene);
        $this->assertStringContainsString('kein Referer', $weitere);
        $this->assertStringNotContainsString('GEHEIM-QUERY', $this->mailRoh($this->sammelmail()));
    }

    // AK2
    public function test_hoechstens_drei_referer_und_drei_quellen_je_pfad_als_ip_und_user_agent(): void
    {
        foreach (['alpha', 'beta', 'gamma', 'delta'] as $i => $name) {
            $this->nichtGefunden('/viele', "https://{$name}.example/seite", "198.51.100.1{$i}", "UA-{$name}");
        }

        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $referer = array_filter(['alpha', 'beta', 'gamma', 'delta'], static fn (string $n): bool => str_contains($text, "{$n}.example"));
        $quellen = array_filter(['alpha', 'beta', 'gamma', 'delta'], static fn (string $n): bool => str_contains($text, "UA-{$n}"));
        $this->assertCount(3, $referer, 'Bis zu 3 verschiedene Referer.');
        $this->assertCount(3, $quellen, 'Bis zu 3 verschiedene Quellen.');
        $this->assertStringContainsString('198.51.100.10 · UA-alpha', $text);
    }

    // AK2
    public function test_quelle_mit_gekuerzter_ip_bei_ip_kuerzen(): void
    {
        config(['alerts.erfassung.ip_kuerzen' => true]);

        $this->toterLink('/gekuerzt', self::IP, 'Testbrowser');

        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $this->assertStringContainsString('203.0.113.0 · Testbrowser', $text);
        $this->assertStringNotContainsString(self::IP, $this->mailRoh($this->sammelmail()));
    }

    // AK2
    public function test_werte_sind_in_der_mail_escaped(): void
    {
        $this->nichtGefunden('/%3Cimg%20src=x%3E', 'http://localhost/%3Cb%3Efett', self::IP, '<script>alert(1)</script>');

        $this->sammelmailVersenden();

        $html = $this->sammelHtml();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
        $this->assertStringNotContainsString('<b>fett', $html);
        $this->assertStringContainsString('<script>alert(1)</script>', $this->sammelText(), 'Als Text sichtbar.');
    }

    // AK3
    public function test_eigene_tote_links_oben_dann_weitere_404_nach_anzahl_und_alphabet(): void
    {
        foreach ([['/eigen-b', 3], ['/eigen-a', 3], ['/eigen-c', 1]] as [$pfad, $n]) {
            for ($i = 0; $i < $n; $i++) {
                $this->toterLink($pfad);
            }
        }
        $this->nichtGefunden('/gemischt', 'http://localhost/start');
        $this->nichtGefunden('/gemischt');
        $this->nichtGefunden('/gemischt');
        $this->nichtGefunden('/gemischt');
        $this->nichtGefunden('/weiter-ohne');
        $this->nichtGefunden('/weiter-ohne');
        $this->nichtGefunden('/weiter-fremd', 'https://www.google.com/search');
        $this->nichtGefunden('/weiter-fremd', 'http://localhost.boese.example/');
        $this->nichtGefunden('/weiter-selbst', 'http://localhost/weiter-selbst');

        $this->sammelmailVersenden();

        $eigene = $this->abschnittEigene();
        $weitere = $this->abschnittWeitere();
        $reihenfolge = ['/gemischt', '/eigen-a', '/eigen-b', '/eigen-c'];
        foreach ($reihenfolge as $pfad) {
            $this->assertPfadEinmal($eigene, $pfad, 'unter „Eigene tote Links“');
            $this->assertPfadFehlt($weitere, $pfad, 'unter „Weitere 404“');
        }
        $this->assertSame($reihenfolge, $this->sortiertNachPosition($eigene, $reihenfolge));

        $reihenfolge = ['/weiter-fremd', '/weiter-ohne', '/weiter-selbst'];
        foreach ($reihenfolge as $pfad) {
            $this->assertPfadEinmal($weitere, $pfad, 'unter „Weitere 404“');
        }
        $this->assertSame($reihenfolge, $this->sortiertNachPosition($weitere, $reihenfolge));
    }

    // AK3
    public function test_fehlender_abschnitt_zeigt_keine(): void
    {
        $this->nichtGefunden('/nur-ohne-referer');

        $this->sammelmailVersenden();

        $this->assertStringContainsString('keine', $this->abschnittEigene());
        $this->assertPfadEinmal($this->abschnittWeitere(), '/nur-ohne-referer');
    }

    /**
     * @param  list<string>  $pfade
     * @return list<string>
     */
    private function sortiertNachPosition(string $text, array $pfade): array
    {
        $positionen = [];
        foreach ($pfade as $pfad) {
            $positionen[$pfad] = $this->position($text, $pfad);
        }
        asort($positionen);

        return array_keys($positionen);
    }

    // AK4
    public function test_scanner_ignorierte_und_dringende_pfade_fehlen_in_der_sammelmail(): void
    {
        config([
            'alerts.erfassung.http_404_ignorieren' => ['entwickler/*'],
            'alerts.erfassung.http_404_dringend' => ['impressum'],
        ]);

        $this->toterLink('/config.env');
        $this->toterLink('/entwickler/alt');
        $this->assertKeineMeldung();
        $this->toterLink('/impressum');
        $this->toterLink('/normal-kaputt');
        $this->assertEineMeldung();

        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $this->assertPfadEinmal($text, '/normal-kaputt');
        foreach (['/config.env', '/entwickler/alt', '/impressum'] as $pfad) {
            $this->assertPfadFehlt($text, $pfad);
        }
    }

    // AK5
    public function test_obergrenze_nennt_die_ersten_pfade_und_den_rest_mit_aufrufen(): void
    {
        config(['alerts.erfassung.http_404_sammelmail.pfade' => 3]);

        $this->toterLink('/eigen');
        foreach (['/w-a' => 5, '/w-b' => 4, '/w-c' => 3, '/w-d' => 2] as $pfad => $n) {
            for ($i = 0; $i < $n; $i++) {
                $this->nichtGefunden($pfad);
            }
        }

        $this->sammelmailVersenden();

        $text = $this->sammelText();
        foreach (['/eigen', '/w-a', '/w-b'] as $pfad) {
            $this->assertPfadEinmal($text, $pfad);
        }
        $this->assertPfadFehlt($text, '/w-c');
        $this->assertPfadFehlt($text, '/w-d');
        $this->assertMatchesRegularExpression('/und 2 weitere Pfade \(5 Aufrufe\)/u', $text);
        $this->assertSame('[Testprojekt] 404-Sammelmeldung 20.10.2026: 5 Pfade, 15 Aufrufe', $this->betreff($this->sammelmail()));
    }

    // AK5
    public function test_obergrenze_ist_standardmaessig_100(): void
    {
        $this->assertEquals(100, $this->konfig()['erfassung']['http_404_sammelmail']['pfade'] ?? null);
    }

    // Randfall: höchstens 1000 Pfade gemerkt, darüber nur Aufrufe gezählt
    public function test_ueber_1000_pfade_zaehlen_alle_aufrufe_mit(): void
    {
        for ($i = 1; $i <= 1001; $i++) {
            $this->nichtGefunden("/bot-{$i}");
        }

        $this->sammelmailVersenden();

        $this->assertMatchesRegularExpression('/: \d+ Pfade, 1001 Aufrufe$/', $this->betreff($this->sammelmail()));
        $this->assertMatchesRegularExpression('/und \d+ weitere Pfade \(901 Aufrufe\)/u', $this->sammelText());
    }

    // AK6
    public function test_ohne_404_verschickt_der_befehl_nichts(): void
    {
        $this->assertSame(0, $this->sammelBefehl('2026-10-20'));

        $this->assertStringContainsString('Keine 404 für', $this->befehlAusgabe());
        $this->assertMatchesRegularExpression('/20\.10\.2026|2026-10-20/', $this->befehlAusgabe());
        $this->assertKeineMeldung();
    }

    // AK6
    public function test_nach_dem_versand_ist_die_sammlung_geleert(): void
    {
        $this->toterLink('/einmal');
        $this->sammelmailVersenden();
        $this->assertCount(1, $this->sammelmails(), 'Aufbau: der erste Aufruf versendet.');

        $this->assertSame(0, $this->sammelBefehl('2026-10-20'));

        $this->assertCount(1, $this->sammelmails());
        $this->assertStringContainsString('Keine 404 für', $this->befehlAusgabe());
    }

    // AK7
    public function test_ohne_option_wird_der_vortag_versendet(): void
    {
        $this->toterLink('/gestern-kaputt');
        $this->travelTo(now()->addDay()->setTime(7, 0));
        $this->toterLink('/heute-kaputt');

        $this->assertSame(0, $this->sammelBefehl());

        $mail = $this->sammelmail();
        $this->assertStringContainsString('20.10.2026', $this->betreff($mail));
        $this->assertPfadEinmal($this->sammelText($mail), '/gestern-kaputt');
        $this->assertPfadFehlt($this->sammelText($mail), '/heute-kaputt');
    }

    /** @return array<string, array{string}> */
    public static function ungueltigeDaten(): array
    {
        return ['Monat 13' => ['2026-13-45'], 'nicht vorhanden' => ['2026-02-30'], 'Wort' => ['gestern'], 'deutsches Format' => ['20.10.2026']];
    }

    // AK7
    #[DataProvider('ungueltigeDaten')]
    public function test_ungueltiges_datum_endet_mit_fehler_und_verschickt_nichts(string $datum): void
    {
        $this->toterLink('/bleibt');

        $this->assertSame(1, $this->sammelBefehl($datum));

        $this->assertNotSame('', trim($this->befehlAusgabe()), 'Fehlermeldung fehlt.');
        $this->assertKeineMeldung();
    }

    // AK8
    public function test_befehl_steht_taeglich_um_sieben_ohne_ueberschneidung_im_zeitplan(): void
    {
        $event = $this->sammelEvent();

        $this->assertNotNull($event, 'alerts:404-sammelmail fehlt im Scheduler.');
        $this->assertSame('0 7 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    // AK8
    #[DefineEnvironment('uhrzeitHalbAcht')]
    public function test_uhrzeit_kommt_aus_der_konfiguration(): void
    {
        $event = $this->sammelEvent();

        $this->assertNotNull($event);
        $this->assertSame('30 7 * * *', $event->expression);
    }

    // AK8
    public function test_uhrzeit_standard_und_umgebungsvariable(): void
    {
        $this->assertSame('07:00', $this->konfig()['erfassung']['http_404_sammelmail']['uhrzeit'] ?? null);
        $this->assertSame('06:15', $this->konfig(['ALERTS_404_SAMMELMAIL_UHRZEIT' => '06:15'])['erfassung']['http_404_sammelmail']['uhrzeit'] ?? null);
    }

    // AK9
    public function test_betreff_ohne_dringend_mit_datum_pfaden_und_aufrufen(): void
    {
        $this->toterLink('/a-kaputt');
        $this->toterLink('/a-kaputt');
        $this->nichtGefunden('/b-kaputt');

        $this->sammelmailVersenden();

        $this->assertSame('[Testprojekt] 404-Sammelmeldung 20.10.2026: 2 Pfade, 3 Aufrufe', $this->betreff($this->sammelmail()));
    }

    // AK9
    public function test_empfaenger_und_kanaele_der_quelle_404(): void
    {
        config([
            'alerts.mail.to' => 'admin@example.com',
            'alerts.mail.to_je_quelle.404' => '404@example.com',
            'alerts.kanaele.404' => ['mail'],
        ]);

        $this->toterLink('/a-kaputt');
        $this->sammelmailVersenden();

        $this->assertSame(['404@example.com'], $this->empfaenger($this->sammelmail()));
        $this->assertCount(0, $this->telegramAnfragen(), 'Quelle 404 nur per Mail.');
    }

    // AK9
    public function test_telegram_und_ntfy_bekommen_nur_die_kopfzeile(): void
    {
        $this->ntfyEinrichten('mail,telegram,ntfy');

        $this->toterLink('/geheimer-pfad-a');
        $this->toterLink('/geheimer-pfad-a');
        $this->nichtGefunden('/geheimer-pfad-b');
        $this->sammelmailVersenden();

        $this->assertCount(1, $this->telegramAnfragen());
        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertPfadEinmal($this->sammelText(), '/geheimer-pfad-a');
        foreach (['Telegram' => $this->telegramNutzlast(), 'ntfy' => $this->ntfyBody().json_encode($this->ntfyAnfragen()[0]->headers())] as $kanal => $text) {
            $this->assertStringContainsString('2 Pfade', $text, $kanal);
            $this->assertStringContainsString('3 Aufrufe', $text, $kanal);
            $this->assertStringNotContainsString('geheimer-pfad', $text, "{$kanal} bekommt keine Liste.");
            $this->assertStringNotContainsString('[DRINGEND]', $text, $kanal);
        }
    }

    // AK9
    public function test_postfach_bekommt_nur_die_kopfzeile(): void
    {
        $this->artisan('migrate')->run();
        config(['alerts.channels' => 'mail,datenbank']);

        $this->toterLink('/geheimer-pfad-a');
        $this->nichtGefunden('/geheimer-pfad-b');
        $this->sammelmailVersenden();

        $zeilen = DB::table('alerts_postfach')->get();
        $this->assertCount(1, $zeilen);
        $inhalt = $zeilen[0]->titel."\n".$zeilen[0]->text;
        $this->assertStringContainsString('2 Pfade', $inhalt);
        $this->assertStringContainsString('2 Aufrufe', $inhalt);
        $this->assertStringNotContainsString('geheimer-pfad', $inhalt);
    }

    // ── B. Häufung entfällt ──────────────────────────────────────────────────

    // AK10
    public function test_fuenfundzwanzig_pfade_einer_ip_ergeben_keine_haeufung_sondern_stehen_in_der_sammelmail(): void
    {
        config(['alerts.erfassung.http_404_sammeln' => ['ab' => 1, 'fenster_sekunden' => 600]]); // Altlast eines Projekts: wird ignoriert

        for ($i = 1; $i <= 25; $i++) {
            $this->toterLink("/scan-{$i}");
            $this->travel(1)->seconds();
        }
        $this->assertKeineMeldung();

        $this->sammelmailVersenden();

        $this->assertSame([], $this->haeufungsMails());
        $this->assertCount(1, $this->mails());
        $text = $this->sammelText();
        for ($i = 1; $i <= 25; $i++) {
            $this->assertPfadEinmal($text, "/scan-{$i}");
        }
    }

    // AK10
    public function test_einstellung_http_404_sammeln_entfaellt(): void
    {
        $this->assertArrayNotHasKey('http_404_sammeln', $this->konfig()['erfassung']);
        $this->assertArrayNotHasKey('http_404_sammeln', $this->konfig(['ALERTS_HTTP_404_SAMMELN_AB' => '5', 'ALERTS_HTTP_404_SAMMELN_FENSTER' => '60'])['erfassung']);
    }

    // ── D. Betrieb und Datenschutz ───────────────────────────────────────────

    // AK16 [kritisch]
    public function test_ip_und_user_agent_stehen_im_cache_nur_verschluesselt(): void
    {
        $this->toterLink('/geheim-quelle', self::IP, 'GeheimerAgent/9.9');

        $store = $this->app['cache']->store('array')->getStore();
        $eintraege = $store->all(false);
        $this->assertNotSame([], $eintraege, 'Aufbau: die Sammlung liegt im Cache.');
        foreach ($eintraege as $schluessel => $eintrag) {
            foreach ([self::IP, '203-0-113-57', '203_0_113_57', 'GeheimerAgent', rawurlencode('GeheimerAgent/9.9'), base64_encode(self::IP)] as $klartext) {
                $this->assertStringNotContainsString($klartext, (string) $schluessel);
                $this->assertStringNotContainsString($klartext, serialize($eintrag['value']));
            }
        }

        // Gegenprobe: die Sammlung trägt IP und User-Agent (verschlüsselt) bis zur Mail.
        $this->sammelmailVersenden();
        $this->assertStringContainsString(self::IP.' · GeheimerAgent/9.9', $this->sammelText());
    }

    // AK16
    public function test_sammlung_laeuft_spaetestens_drei_tage_nach_dem_tag_ab(): void
    {
        $this->toterLink('/ablauf');

        $grenze = now()->startOfDay()->addDays(4)->getTimestamp();
        $eintraege = $this->app['cache']->store('array')->getStore()->all(false);
        $this->assertNotSame([], $eintraege);
        foreach ($eintraege as $schluessel => $eintrag) {
            $this->assertGreaterThan(0, (float) $eintrag['expiresAt'], "{$schluessel} läuft nie ab.");
            $this->assertLessThanOrEqual($grenze, (float) $eintrag['expiresAt'], "{$schluessel} läuft zu spät ab.");
        }
    }

    // AK16
    public function test_sammlung_liegt_im_cache_store_der_drosselung(): void
    {
        config(['cache.stores.zweit' => ['driver' => 'array'], 'alerts.drosselung.store' => 'zweit']);

        $this->toterLink('/im-zweit-store');

        $this->assertNotSame([], $this->app['cache']->store('zweit')->getStore()->all(false));
        $this->assertSame([], $this->app['cache']->store('array')->getStore()->all(false));
        $this->sammelmailVersenden();
        $this->assertPfadEinmal($this->sammelText(), '/im-zweit-store');
    }

    // AK16 angenaehert: echte Gleichzeitigkeit (Cache-Lock) ist im Test nicht nachweisbar; geprüft wird nur, dass jede Zählung ankommt.
    public function test_aufeinanderfolgende_anfragen_verlieren_keine_zaehlung_angenaehert(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->toterLink('/oft');
        }

        $this->sammelmailVersenden();

        $this->assertStringEndsWith(': 1 Pfade, 12 Aufrufe', $this->betreff($this->sammelmail()));
    }

    // Nicht-Ziel: keine Datenbanktabelle, keine Datei
    public function test_sammlung_ohne_datenbank(): void
    {
        $abfragen = 0;
        DB::listen(function () use (&$abfragen): void {
            $abfragen++;
        });

        $this->toterLink('/ohne-db');
        $this->sammelmailVersenden();

        $this->assertCount(1, $this->sammelmails(), 'Aufbau: Sammlung und Versand liefen.');
        $this->assertSame(0, $abfragen);
    }

    // Randfall: Tageswechsel – ein 404 zählt zum Tag seines Eintreffens in app.timezone
    public function test_tag_richtet_sich_nach_app_timezone(): void
    {
        $vorher = date_default_timezone_get();
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');

        try {
            $this->travelTo(CarbonImmutable::parse('2026-10-20 23:30:00', 'UTC')); // Berlin: 21.10. 01:30
            $this->toterLink('/nach-mitternacht');

            $this->assertSame(0, $this->sammelBefehl('2026-10-20'));
            $this->assertCount(0, $this->sammelmails(), 'Gehört nicht zum 20.10. (Berlin).');

            $this->sammelmailVersenden('2026-10-21');
            $this->assertPfadEinmal($this->sammelText(), '/nach-mitternacht');
        } finally {
            date_default_timezone_set($vorher);
        }
    }

    // AK17
    public function test_cache_ausfall_beim_sammeln_laesst_die_anfrage_unberuehrt_ohne_einzelmail(): void
    {
        $this->kaputtenCacheEinrichten();

        $this->toterLink('/kaputter-cache-1');
        $this->toterLink('/kaputter-cache-2');

        $this->assertKeineMeldung();
        $this->assertNotSame([], $this->logsMitLevel('warning'));
        $this->assertStringContainsString('RuntimeException', $this->logText());
    }

    // AK17
    public function test_cache_ausfall_beim_befehl_endet_mit_fehler_und_verschickt_nichts(): void
    {
        $this->toterLink('/vor-dem-ausfall');
        $this->kaputtenCacheEinrichten();

        $this->assertSame(1, $this->sammelBefehl('2026-10-20'));

        $this->assertKeineMeldung();
        $this->assertTrue($this->logsMitLevel('warning') !== [] || trim($this->befehlAusgabe()) !== '', 'Warnung fehlt.');

        // Gegenprobe: mit gesundem Store kommt dieselbe Sammlung an.
        config(['alerts.drosselung.store' => null]);
        $this->sammelmailVersenden();
        $this->assertPfadEinmal($this->sammelText(), '/vor-dem-ausfall');
    }

    /** @return array<string, array{string}> */
    public static function schalter(): array
    {
        return ['alerts.enabled' => ['alerts.enabled'], 'erfassung.http_404' => ['alerts.erfassung.http_404']];
    }

    // AK18
    #[DataProvider('schalter')]
    public function test_schalter_aus_sammelt_nichts_und_meldet_nichts_dringend(string $schluessel): void
    {
        config([$schluessel => false, 'alerts.erfassung.http_404_dringend' => ['impressum']]);

        $this->toterLink('/aus-kaputt');
        $this->toterLink('/impressum');
        $this->assertKeineMeldung();

        config([$schluessel => true]);
        $this->assertSame(0, $this->sammelBefehl('2026-10-20'));
        $this->assertStringContainsString('Keine 404 für', $this->befehlAusgabe());
        $this->assertKeineMeldung();

        // Gegenprobe: eingeschaltet wird gesammelt und dringend gemeldet.
        $this->toterLink('/an-kaputt');
        $this->toterLink('/impressum');
        $this->assertEineMeldung();
        $this->sammelmailVersenden();
        $this->assertPfadEinmal($this->sammelText(), '/an-kaputt');
        $this->assertPfadFehlt($this->sammelText(), '/aus-kaputt');
    }
}
