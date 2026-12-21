<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;
use ITHilbert\Alerts\Tests\LadeKonfig;
use ITHilbert\Alerts\Tests\SammelmailHilfen;
use ITHilbert\Alerts\Tests\TestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

/** 404-sammelmail (#4450), Abschnitt C: dringende 404-Pfade und echte Fehler mit „[DRINGEND]“ (AK11–AK15). */
final class Http404DringendTest extends TestCase
{
    use LadeKonfig;
    use SammelmailHilfen;

    private const IP = '203.0.113.57';

    private const DRINGEND = '[DRINGEND] [Testprojekt] ';

    private function nutzer(): User
    {
        return (new User)->forceFill(['id' => 42, 'name' => 'Erika Muster', 'email' => 'erika@example.com']);
    }

    private function port(string $titel = 'Rechtstext nicht lieferbar'): void
    {
        $this->app->make(AlertReporter::class)->melde(new Meldung(schluessel: 'port.eins', titel: $titel));
    }

    // ── AK11 ─────────────────────────────────────────────────────────────────

    /** @return array<string, array{?string}> */
    public static function referer(): array
    {
        return [
            'ohne Referer' => [null],
            'fremder Referer' => ['https://www.google.com/search'],
            'eigener Referer' => ['http://localhost/start'],
            'Selbstverweis' => ['http://localhost/impressum'],
        ];
    }

    // AK11
    #[DataProvider('referer')]
    public function test_dringender_pfad_wird_sofort_mit_kennzeichen_und_details_gemeldet(?string $referer): void
    {
        config(['alerts.erfassung.http_404_dringend' => ['impressum', 'datenschutz', 'agb']]);

        $this->nichtGefunden('/impressum', $referer, self::IP, 'Testbrowser/1.0');

        $this->assertEineMeldung();
        $betreff = $this->betreff($this->mail());
        $this->assertSame(self::DRINGEND.'Seite nicht gefunden (404)', $betreff);
        $text = $this->mailText($this->mail());
        $this->assertStringContainsString('Quelle: 404', $text);
        $this->assertStringContainsString('http://localhost/impressum', $text);
        $this->assertStringContainsString('IP: '.self::IP, $text);
        $this->assertStringContainsString('User-Agent: Testbrowser/1.0', $text);
        if ($referer !== null) {
            $this->assertStringContainsString('Referer: '.$referer, $text);
        }
    }

    // AK11
    public function test_dringender_pfad_wird_je_pfad_gedrosselt_und_hat_einen_freigabe_link(): void
    {
        config(['alerts.erfassung.http_404_dringend' => ['impressum', 'agb']]);

        $this->nichtGefunden('/impressum');
        $this->nichtGefunden('/impressum', 'http://localhost/start');
        $this->assertEineMeldung();
        $this->assertNotSame('', $this->freigabeLinkAus($this->mailRoh($this->mail())));

        $this->nichtGefunden('/agb');
        $this->assertCount(2, $this->mails(), 'Anderer Pfad, eigene Sperre.');
    }

    // AK11 – nicht gelistete Pfade gehen nicht sofort raus
    public function test_nicht_gelisteter_pfad_mit_eigenem_referer_wird_nicht_sofort_gemeldet(): void
    {
        config(['alerts.erfassung.http_404_dringend' => ['impressum']]);

        $this->nichtGefunden('/impressum-alt', 'http://localhost/start');
        $this->assertKeineMeldung();

        $this->nichtGefunden('/impressum', 'http://localhost/start');
        $this->assertEineMeldung(); // Gegenprobe
    }

    // ── AK12 ─────────────────────────────────────────────────────────────────

    // AK12
    public function test_env_kommagetrennt_mit_leerzeichen_fuehrendem_schraegstrich_und_leeren_eintraegen(): void
    {
        $liste = $this->konfig(['ALERTS_404_DRINGEND' => ' impressum , /datenschutz,, ,agb ,'])['erfassung']['http_404_dringend'] ?? null;
        $this->assertIsArray($liste);
        $this->assertCount(3, $liste, 'Leere Einträge fallen weg.');
        config(['alerts.erfassung.http_404_dringend' => $liste]);

        $this->nichtGefunden('/impressum');
        $this->nichtGefunden('/datenschutz');
        $this->nichtGefunden('/agb');

        $this->assertCount(3, $this->mails());
        foreach ($this->mails() as $mail) {
            $this->assertStringStartsWith(self::DRINGEND, $this->betreff($mail));
        }
    }

    /** @return array<string, array{?string}> */
    public static function leereEnv(): array
    {
        return ['nicht gesetzt' => [null], 'leer gesetzt' => [''], 'nur Kommas' => [' , ,']];
    }

    // AK12
    #[DataProvider('leereEnv')]
    public function test_ohne_eintrag_ist_die_liste_leer_und_kein_404_dringend(?string $wert): void
    {
        $konfig = $this->konfig($wert === null ? [] : ['ALERTS_404_DRINGEND' => $wert]);
        $this->assertArrayHasKey('http_404_dringend', $konfig['erfassung']);
        $this->assertSame([], $konfig['erfassung']['http_404_dringend']);

        config(['alerts.erfassung.http_404_dringend' => $konfig['erfassung']['http_404_dringend']]);
        $this->nichtGefunden('/impressum', 'http://localhost/start');
        $this->assertKeineMeldung();
    }

    // AK12
    public function test_muster_mit_platzhalter_ohne_gross_kleinschreibung_auf_dem_dekodierten_pfad(): void
    {
        config(['alerts.erfassung.http_404_dringend' => ['rechtliches/*', 'IMPRESSUM', 'über uns']]);

        $this->nichtGefunden('/rechtliches/agb');
        $this->nichtGefunden('/Impressum');
        $this->nichtGefunden('/%C3%BCber%20uns');
        $this->assertCount(3, $this->mails());

        // Gegenprobe: ähnliche Pfade sind nicht dringend.
        $this->nichtGefunden('/rechtliches');
        $this->nichtGefunden('/impressum/alt');
        $this->nichtGefunden('/neu/rechtliches/agb');
        $this->assertCount(3, $this->mails());
    }

    // AK12 (Review-Fund): auch als Array in config/alerts.php sind führender / und Leerzeichen egal
    public function test_array_aus_der_projekt_config_mit_schraegstrich_und_leerzeichen(): void
    {
        config(['alerts.erfassung.http_404_dringend' => ['/impressum', ' agb ', '']]);

        $this->nichtGefunden('/impressum');
        $this->nichtGefunden('/agb');

        $this->assertCount(2, $this->mails());
    }

    // ── AK13 ─────────────────────────────────────────────────────────────────

    // AK13
    public function test_dringend_hat_vorrang_vor_der_scanner_liste(): void
    {
        $this->nichtGefunden('/wp-login.php', 'http://localhost/start');
        $this->assertKeineMeldung(); // Gegenprobe: Scanner-Pfad ohne Eintrag bleibt still

        config(['alerts.erfassung.http_404_dringend' => ['wp-login.php']]);
        $this->nichtGefunden('/wp-login.php');

        $this->assertEineMeldung();
        $this->assertStringStartsWith(self::DRINGEND, $this->betreff($this->mail()));
    }

    // AK13
    public function test_dringend_hat_vorrang_vor_der_ignorierliste(): void
    {
        config(['alerts.erfassung.http_404_ignorieren' => ['rechtliches/*']]);
        $this->nichtGefunden('/rechtliches/impressum', 'http://localhost/start');
        $this->assertKeineMeldung(); // Gegenprobe

        config(['alerts.erfassung.http_404_dringend' => ['rechtliches/impressum']]);
        $this->nichtGefunden('/rechtliches/impressum');

        $this->assertEineMeldung();
        $this->assertStringStartsWith(self::DRINGEND, $this->betreff($this->mail()));
    }

    // ── AK14 ─────────────────────────────────────────────────────────────────

    // AK14
    public function test_unbehandelte_exception_aus_einer_route_traegt_dringend(): void
    {
        $this->get('/kaputt')->assertStatus(500);

        $this->assertEineMeldung();
        $this->assertSame(self::DRINGEND.'RuntimeException', $this->betreff($this->mail()));
    }

    // AK14
    public function test_datenbank_nicht_erreichbar_traegt_dringend(): void
    {
        $this->meldeException(new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused')));

        $this->assertEineMeldung();
        $this->assertSame(self::DRINGEND.'QueryException', $this->betreff($this->mail()));
    }

    /** @return array<string, array{string}> */
    public static function kritischeLevel(): array
    {
        return ['critical' => ['critical'], 'alert' => ['alert'], 'emergency' => ['emergency']];
    }

    // AK14
    #[DataProvider('kritischeLevel')]
    public function test_log_ab_critical_traegt_dringend(string $level): void
    {
        Log::log($level, 'Zahlungsdienst antwortet nicht');

        $this->assertEineMeldung();
        $this->assertSame(self::DRINGEND.'Zahlungsdienst antwortet nicht', $this->betreff($this->mail()));
    }

    // AK14
    public function test_port_meldung_bleibt_ohne_kennzeichen(): void
    {
        $this->meldeException($this->ausnahme());
        $this->assertStringStartsWith(self::DRINGEND, $this->betreff($this->mail(0))); // Gegenprobe

        $this->port();

        $this->assertCount(2, $this->mails());
        $this->assertSame('[Testprojekt] Rechtstext nicht lieferbar', $this->betreff($this->mail(1)));
        $this->assertStringNotContainsString('[DRINGEND]', $this->telegramText(1));
    }

    // AK14
    public function test_403_bleibt_ohne_kennzeichen(): void
    {
        $this->actingAs($this->nutzer())->get('/verboten')->assertForbidden();

        $this->assertEineMeldung();
        $this->assertStringContainsString('Quelle: 403', $this->mailText($this->mail()));
        $this->assertStringStartsWith('[Testprojekt] ', $this->betreff($this->mail()));
        $this->assertStringNotContainsString('[DRINGEND]', $this->betreff($this->mail()));
        $this->assertStringNotContainsString('[DRINGEND]', $this->telegramText());
    }

    // ── AK15 ─────────────────────────────────────────────────────────────────

    // AK15
    public function test_telegram_beginnt_bei_dringenden_meldungen_mit_dem_kennzeichen(): void
    {
        config(['alerts.erfassung.http_404_dringend' => ['impressum']]);

        $this->meldeException($this->ausnahme());
        Log::critical('Speicher voll');
        $this->nichtGefunden('/impressum');

        $this->assertCount(3, $this->telegramAnfragen());
        foreach ([0, 1, 2] as $i) {
            $this->assertStringStartsWith('[DRINGEND]', $this->telegramText($i));
        }
    }

    // AK15
    public function test_ntfy_titel_beginnt_bei_dringenden_meldungen_mit_dem_kennzeichen(): void
    {
        $this->ntfyEinrichten();

        $this->meldeException($this->ausnahme());
        $this->port();

        $this->assertCount(2, $this->ntfyAnfragen());
        $this->assertSame([self::DRINGEND.'RuntimeException'], $this->ntfyAnfragen()[0]->header('Title'));
        $this->assertSame(['[Testprojekt] Rechtstext nicht lieferbar'], $this->ntfyAnfragen()[1]->header('Title'), 'Port bleibt ohne Kennzeichen.');
    }

    // AK15
    public function test_postfach_eintrag_beginnt_bei_dringenden_meldungen_mit_dem_kennzeichen(): void
    {
        $this->artisan('migrate')->run();
        config(['alerts.channels' => 'datenbank']);

        $this->meldeException($this->ausnahme());
        $this->port();

        $zeilen = DB::table('alerts_postfach')->orderBy('id')->get();
        $this->assertCount(2, $zeilen);
        $this->assertTrue(
            str_starts_with((string) $zeilen[0]->titel, '[DRINGEND]') || str_starts_with((string) $zeilen[0]->text, '[DRINGEND]'),
            'Postfach-Eintrag der Exception beginnt nicht mit [DRINGEND].',
        );
        $this->assertStringNotContainsString('[DRINGEND]', $zeilen[1]->titel.$zeilen[1]->text);
    }
}
