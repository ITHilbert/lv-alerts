<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;
use ITHilbert\Alerts\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** push-kanaele: mehrere Kanäle parallel mit Ausfällen (AK6) und Kanäle je Quelle (AK7). */
final class PushKanaeleTest extends TestCase
{
    private function alleKanaele(): void
    {
        $this->ntfyEinrichten('mail,telegram,ntfy,datenbank');
    }

    private function melde(string $schluessel = 'push.eins'): void
    {
        $this->app->make(AlertReporter::class)->melde(new Meldung(schluessel: $schluessel, titel: 'Push-Titel'));
    }

    private function zeilen(): int
    {
        return DB::table('alerts_postfach')->count();
    }

    private function assertLogOhneGeheimnisse(): void
    {
        $log = $this->logText();
        $this->assertStringNotContainsString(self::NTFY_TOKEN, $log);
        $this->assertStringNotContainsString(self::NTFY_HOST, $log);
        $this->assertStringNotContainsString(self::NTFY_TOPIC, $log);
    }

    /** @return array<string, array{string}> */
    public static function ntfy_ausfaelle(): array
    {
        return ['antwortet mit 500' => ['500'], 'nicht erreichbar' => ['timeout']];
    }

    // AK6
    #[DataProvider('ntfy_ausfaelle')]
    public function test_ausfall_von_ntfy_stoppt_die_anderen_kanaele_nicht(string $fall): void
    {
        $this->artisan('migrate')->run();
        $this->alleKanaele();
        $fall === '500' ? $this->ntfyStoert() : $this->ntfyNichtErreichbar();

        $this->melde();

        // Aufbau: ntfy wurde wirklich versucht.
        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertCount(1, $this->mails());
        $this->assertCount(1, $this->telegramAnfragen());
        $this->assertSame(1, $this->zeilen());
        $this->assertNotEmpty($this->logsMitLevel('warning'), 'Warnung fehlt: '.$this->logText());
        $this->assertLogOhneGeheimnisse();
    }

    // AK6
    public function test_fehlende_postfach_tabelle_stoppt_die_anderen_kanaele_nicht(): void
    {
        // Keine Migration: die Tabelle fehlt.
        $this->alleKanaele();

        $this->melde();

        $this->assertCount(1, $this->mails());
        $this->assertCount(1, $this->telegramAnfragen());
        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertNotEmpty($this->logsMitLevel('warning'), 'Warnung fehlt: '.$this->logText());
        $this->assertLogOhneGeheimnisse();

        // Gegenprobe: nach der Migration schreibt der Kanal (der Ausfall lag an der Tabelle).
        $this->artisan('migrate')->run();
        $this->melde('push.zwei');
        $this->assertSame(1, $this->zeilen());
    }

    // AK7
    public function test_ntfy_und_datenbank_sind_gueltige_namen_je_quelle(): void
    {
        $this->artisan('migrate')->run();
        $this->alleKanaele();
        config(['alerts.kanaele.meldung' => ['ntfy', 'datenbank']]);

        $this->melde();

        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertSame(1, $this->zeilen());
        $this->assertCount(0, $this->mails());
        $this->assertCount(0, $this->telegramAnfragen());
        foreach ($this->logsMitLevel('warning') as $eintrag) {
            // einzelwort: Teilwort aus der Warnung „Unbekannter Kanal“, steht in Warnungen sonst nie
            $this->assertStringNotContainsString('nbekannt', $eintrag->message, 'Gültige Namen wurden als unbekannt gewarnt.');
        }

        // Gegenprobe: eine Quelle ohne Eintrag nutzt weiter alle vier Kanäle.
        $this->meldeException($this->ausnahme());
        $this->assertCount(1, $this->mails());
        $this->assertCount(1, $this->telegramAnfragen());
        $this->assertCount(2, $this->ntfyAnfragen());
        $this->assertSame(2, $this->zeilen());
    }

    /** @return array<string, array{string}> */
    public static function einschraenkung(): array
    {
        return ['nur ntfy' => ['ntfy'], 'nur datenbank' => ['datenbank']];
    }

    // AK7
    #[DataProvider('einschraenkung')]
    public function test_einschraenkung_je_quelle_wirkt_auch_auf_die_neuen_kanaele(string $kanal): void
    {
        $this->artisan('migrate')->run();
        $this->alleKanaele();
        config(['alerts.kanaele.meldung' => [$kanal]]);

        $this->melde();

        $this->assertCount($kanal === 'ntfy' ? 1 : 0, $this->ntfyAnfragen());
        $this->assertSame($kanal === 'datenbank' ? 1 : 0, $this->zeilen());
        $this->assertCount(0, $this->mails());
        $this->assertCount(0, $this->telegramAnfragen());

        // Gegenprobe: ohne Einschränkung gehen beide neuen Kanäle.
        config(['alerts.kanaele' => []]);
        $this->melde('push.zwei');
        $this->assertCount(1 + ($kanal === 'ntfy' ? 1 : 0), $this->ntfyAnfragen());
        $this->assertSame(1 + ($kanal === 'datenbank' ? 1 : 0), $this->zeilen());
    }
}
