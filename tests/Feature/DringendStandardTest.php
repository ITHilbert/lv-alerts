<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Support\Env;
use ITHilbert\Alerts\AlertsServiceProvider;
use ITHilbert\Alerts\Tests\SammelmailHilfen;
use ITHilbert\Alerts\Tests\TestCase;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 404-sammelmail AK20/AK21 (#4467): Impressum ist im Paket-Standard dringend, Projekt und Umgebung ergänzen nur.
 *
 * Die Projekt-Config steht wie `config/alerts.php` vor der Registrierung des Providers.
 */
final class DringendStandardTest extends TestCase
{
    use SammelmailHilfen;

    private const DRINGEND = '[DRINGEND] [Testprojekt] Seite nicht gefunden (404)';

    private const IMPRESSUM = ['impressum', 'imprint', '*/impressum', '*/imprint'];

    protected function tearDown(): void
    {
        Env::getRepository()->clear('ALERTS_404_DRINGEND');

        parent::tearDown();
    }

    /** @param Application $app */
    protected function projektNurDringend($app): void
    {
        $app['config']->set('alerts.erfassung', ['http_404_dringend' => ['datenschutz', '/agb', 'impressum']]);
    }

    /** @param Application $app */
    protected function projektLeereListe($app): void
    {
        $app['config']->set('alerts.erfassung', ['http_404_dringend' => []]);
    }

    /** @param Application $app */
    protected function umgebung($app): void
    {
        Env::getRepository()->set('ALERTS_404_DRINGEND', 'widerruf, /impressum');
    }

    /** @return array<string, array{string}> */
    public static function impressumPfade(): array
    {
        return [
            'impressum' => ['/impressum'],
            'de/impressum' => ['/de/impressum'],
            'imprint' => ['/imprint'],
            'en/imprint' => ['/en/imprint'],
        ];
    }

    // AK20
    #[DataProvider('impressumPfade')]
    public function test_impressum_ist_ohne_eigene_konfiguration_sofort_dringend(string $pfad): void
    {
        $this->nichtGefunden($pfad);

        $this->assertEineMeldung();
        $this->assertSame(self::DRINGEND, $this->betreff($this->mail()));
    }

    // AK20 – Gegenprobe
    public function test_andere_pfade_sind_im_standard_nicht_dringend(): void
    {
        foreach (['/impressum-alt', '/impressum/alt', '/datenschutz'] as $pfad) {
            $this->nichtGefunden($pfad, 'http://localhost/start');
        }

        $this->assertKeineMeldung();
    }

    // AK21
    #[DefineEnvironment('projektNurDringend')]
    public function test_pfade_des_projekts_und_impressum_sind_dringend(): void
    {
        foreach (['/datenschutz', '/agb', '/impressum', '/de/impressum'] as $pfad) {
            $this->nichtGefunden($pfad);
        }

        $this->assertCount(4, $this->mails());
        foreach ($this->mails() as $mail) {
            $this->assertSame(self::DRINGEND, $this->betreff($mail));
        }
    }

    // AK21
    #[DefineEnvironment('projektNurDringend')]
    public function test_scanner_liste_und_schalter_behalten_den_paket_standard(): void
    {
        $standard = (require __DIR__.'/../../src/Config/alerts.php')['erfassung'];
        $erfassung = config('alerts.erfassung');
        unset($standard['http_404_dringend'], $erfassung['http_404_dringend']);
        $this->assertEquals($standard, $erfassung);

        $this->nichtGefunden('/wp-login.php', 'http://localhost/start');
        $this->nichtGefunden('/normal-kaputt', 'http://localhost/start');
        $this->assertKeineMeldung();
        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $this->assertPfadEinmal($text, '/normal-kaputt');
        $this->assertPfadFehlt($text, '/wp-login.php');
    }

    // AK21
    #[DefineEnvironment('projektLeereListe')]
    public function test_leere_liste_des_projekts_nimmt_das_impressum_nicht_weg(): void
    {
        $this->assertSame(self::IMPRESSUM, config('alerts.erfassung.http_404_dringend'));
    }

    // AK21
    #[DefineEnvironment('umgebung')]
    #[DefineEnvironment('projektNurDringend')]
    public function test_umgebung_und_projekt_ergaenzen_den_standard_ohne_dubletten(): void
    {
        $this->assertSame([...self::IMPRESSUM, 'widerruf', 'datenschutz', 'agb'], config('alerts.erfassung.http_404_dringend'));
    }

    // AK21 – config:cache: Umgebung beim Start leer, gecachte Einträge bleiben
    #[DefineEnvironment('umgebung')]
    #[DefineEnvironment('projektNurDringend')]
    public function test_gecachte_config_bleibt_beim_erneuten_zusammenfuehren_unveraendert(): void
    {
        $gecacht = config('alerts');
        $this->assertContains('widerruf', $gecacht['erfassung']['http_404_dringend']);
        Env::getRepository()->clear('ALERTS_404_DRINGEND');

        (new AlertsServiceProvider($this->app))->register();

        $this->assertSame($gecacht['erfassung'], config('alerts.erfassung'));
    }
}
