<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use ITHilbert\Alerts\Tests\LadeKonfig;
use ITHilbert\Alerts\Tests\SammelmailHilfen;
use ITHilbert\Alerts\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;

/**
 * Scanner-404 nicht melden (#626): Scanner-Liste (AK1–AK4, AK18–AK20), IP und User-Agent (AK12, AK13).
 *
 * Abschnitt B (Sammelmeldung je IP, AK5–AK11), AK14–AK16 sind durch 404-sammelmail (#4450) ersetzt.
 * Seitdem prüft die Scanner-Liste, dass ein Pfad in der täglichen Sammelmail fehlt; IP und User-Agent
 * als Details „IP:“/„User-Agent:“ stehen in sofortigen 404-Meldungen, also bei dringenden Pfaden.
 */
final class ScannerRauschenTest extends TestCase
{
    use LadeKonfig;
    use SammelmailHilfen;

    private const IP = '203.0.113.57';

    private const SCANNER_PFADE = [
        '/.env', '/config.env', '/aws.env', '/.env.local', '/backend/.env', '/.git/config', '/wp-json',
        '/wp-json/wp/v2/users', '/wp-login.php', '/wp-admin/setup-config.php', '/blog/wp-login.php',
        '/xmlrpc.php', '/phpmyadmin/index.php', '/graphql', '/api/graphql', '/v1/graphql',
        '/mailto:%6B%6F%6E%74%61%6B%74%40example.com', '/tel:+495251123456', '/backup.sql', '/index.php.bak',
    ];

    /** AK18 (#946): Sitemap-Pfade, die Scanner abklopfen. */
    private const SITEMAP_SCANNER_PFADE = [
        '/sitemap_index.xml', '/wp-sitemap.xml', '/sitemap.xml.gz', '/sitemap_index.xml.gz',
        '/sitemap-index.xml', '/sitemap-index.xml.gz', '/sitemaps.xml',
    ];

    /** AK19 (#4427): weitere Scanner-Pfade aus dem 404-Check vom 20.12.2026. */
    private const WEITERE_SCANNER_PFADE = [
        '/app.js.map', '/css/app.css.map', '/_kit/mail-schutz.js.map', '/vendor/consentlaw/banner.js.map',
        '/config.json', '/config.js', '/telescope', '/telescope/requests', '/_ignition/health-check',
        '/plugins/system/sourcerer/sourcerer.xml', '/administrator/manifests/packages/pkg_sourcerer.xml',
        '/language/en-GB/en-GB.pkg_sourcerer.sys.ini', '/livewire/update', '/public/livewire/update',
    ];

    /** AK20 (#4448): Konfig-Sonden aus dem 404-Check vom 21.12.2026. */
    private const KONFIG_SONDEN = [
        '/.vite/manifest.json', '/asset-manifest.json', '/env.js', '/env.json', '/.env.production',
        '/runtime-config.js', '/runtime-config.json', '/firebase-config.json', '/.well-known/openid-configuration',
    ];

    /** AK21 (#4467): Konfig-Sonden aus dem 404-Check vom 22.12.2026. */
    private const WEITERE_KONFIG_SONDEN = ['/openapi.json', '/appsettings.json', '/env-config.js', '/storage/logs/laravel.log'];

    protected function setUp(): void
    {
        parent::setUp();

        // Sofortige 404-Meldungen gibt es nur noch für dringende Pfade (404-sammelmail AK11).
        config(['alerts.erfassung.http_404_dringend' => ['dringend/*']]);
    }

    // ── Helfer ───────────────────────────────────────────────────────────────

    private function nutzer(): User
    {
        return (new User)->forceFill(['id' => 42, 'name' => 'Erika Muster', 'email' => 'erika@example.com']);
    }

    /** 404-Anfrage mit internem Referer von einer IP. */
    private function anfrage(string $pfad, string $ip = self::IP, string $ua = 'TestScanner/1.0', ?string $referer = 'http://localhost/start'): void
    {
        $this->nichtGefunden($pfad, $referer, $ip, $ua);
    }

    /**
     * Fragt die Pfade an; keiner geht sofort raus. Danach steht jeder Pfad aus $gemeldet genau einmal
     * und kein Pfad aus $still in der Sammelmail.
     *
     * @param  list<string>  $still
     * @param  list<string>  $gemeldet
     */
    private function pruefeSammelmail(array $still, array $gemeldet): void
    {
        foreach ([...$still, ...$gemeldet] as $pfad) {
            $this->anfrage($pfad);
        }
        $this->assertKeineMeldung();

        $this->sammelmailVersenden();

        $text = $this->sammelText();
        foreach ($gemeldet as $pfad) {
            $this->assertPfadEinmal($text, $pfad);
        }
        foreach ($still as $pfad) {
            $this->assertPfadFehlt($text, $pfad);
        }
    }

    private function mailHtml(int $index = 0): string
    {
        $original = $this->mail($index)->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $original);

        return (string) $original->getHtmlBody();
    }

    // ── A. Standard-Ignorierliste ────────────────────────────────────────────

    // AK1
    public function test_scanner_pfade_aus_dem_paket_standard_werden_nicht_gemeldet(): void
    {
        $this->pruefeSammelmail(self::SCANNER_PFADE, ['/leistungen/alt']);
    }

    // AK2
    public function test_scanner_liste_steht_als_array_in_der_paket_config(): void
    {
        $liste = $this->konfig()['erfassung']['http_404_scanner'] ?? null;

        $this->assertIsArray($liste);
        $this->assertNotSame([], $liste);
        foreach ($liste as $muster) {
            $this->assertIsString($muster);
            $this->assertNotSame('', $muster);
        }
    }

    // AK2
    public function test_scanner_liste_hat_keine_umgebungsvariable(): void
    {
        $standard = $this->konfig()['erfassung']['http_404_scanner'] ?? null;
        $this->assertIsArray($standard);
        $this->assertNotSame([], $standard);

        foreach (['ALERTS_HTTP_404_SCANNER', 'ALERTS_HTTP_404_SCANNER_LISTE'] as $name) {
            $this->assertSame($standard, $this->konfig([$name => 'geheim/*'])['erfassung']['http_404_scanner'], "{$name} darf die Liste nicht ändern.");
        }
    }

    // AK2
    public function test_muster_der_scanner_liste_ohne_fuehrenden_schraegstrich_mit_platzhalter_und_ohne_gross_kleinschreibung(): void
    {
        config(['alerts.erfassung.http_404_scanner' => ['Geheim/*', 'FALLE.php']]);

        $this->pruefeSammelmail(['/geheim/unterseite/x', '/GEHEIM/X', '/falle.PHP'], ['/oeffentlich/x']);
    }

    // AK2
    public function test_muster_der_scanner_liste_gelten_fuer_den_dekodierten_pfad(): void
    {
        config(['alerts.erfassung.http_404_scanner' => ['geheim seite/*']]);

        $this->anfrage('/geheim%20seite/x');
        $this->anfrage('/geheim-seite/x');
        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $this->assertPfadEinmal($text, '/geheim-seite/x');
        $this->assertStringNotContainsString('geheim seite', $text);
        $this->assertStringNotContainsString('geheim%20seite', $text);
    }

    // AK3
    public function test_projekt_liste_und_scanner_standard_gelten_zusammen(): void
    {
        config(['alerts.erfassung.http_404_ignorieren' => ['entwickler/*', 'manifest.json']]);

        $this->pruefeSammelmail(['/entwickler/alt', '/manifest.json', '/config.env'], ['/leistungen/alt']);
    }

    // AK4
    public function test_leere_scanner_liste_schaltet_die_scanner_muster_ab(): void
    {
        config(['alerts.erfassung.http_404_scanner' => []]);

        $this->pruefeSammelmail([], ['/config.env', '/wp-login.php']);
    }

    // AK4
    public function test_eigene_scanner_liste_ersetzt_den_standard(): void
    {
        config(['alerts.erfassung.http_404_scanner' => ['geheim/*']]);

        $this->pruefeSammelmail(['/geheim/x'], ['/config.env']);
    }

    // ── C. IP und User-Agent (sofortige 404-Meldung = dringender Pfad) ───────

    // AK12
    public function test_dringende_404_meldung_enthaelt_ip_und_user_agent_in_mail_und_telegram(): void
    {
        $this->anfrage('/dringend/alt', self::IP, 'Mozilla/5.0 Testbrowser');

        $this->assertEineMeldung();
        foreach ([$this->mailText($this->mail()), $this->telegramText()] as $text) {
            $this->assertStringContainsString('IP: '.self::IP, $text);
            $this->assertStringContainsString('User-Agent: Mozilla/5.0 Testbrowser', $text);
        }
    }

    // AK12
    public function test_403_meldung_enthaelt_ip_und_user_agent_in_mail_und_telegram(): void
    {
        $this->actingAs($this->nutzer())
            ->withServerVariables(['REMOTE_ADDR' => self::IP, 'HTTP_USER_AGENT' => 'Mozilla/5.0 Testbrowser'])
            ->get('/verboten')->assertForbidden();

        $this->assertEineMeldung();
        foreach ([$this->mailText($this->mail()), $this->telegramText()] as $text) {
            $this->assertStringContainsString('Quelle: 403', $text);
            $this->assertStringContainsString('IP: '.self::IP, $text);
            $this->assertStringContainsString('User-Agent: Mozilla/5.0 Testbrowser', $text);
        }
    }

    // AK12
    public function test_user_agent_ueber_200_zeichen_wird_auf_200_zeichen_gekuerzt(): void
    {
        $this->anfrage('/dringend/lang-1', ua: str_repeat('a', 200));
        $this->anfrage('/dringend/lang-2', ua: str_repeat('b', 300));

        $this->assertCount(2, $this->mails());
        foreach ([$this->mailText($this->mail(0)), $this->telegramText(0)] as $text) {
            $this->assertStringContainsString('User-Agent: '.str_repeat('a', 200), $text, 'Genau 200 Zeichen bleiben unverändert.');
            $this->assertStringNotContainsString('…', $text);
        }
        foreach ([$this->mailText($this->mail(1)), $this->telegramText(1)] as $text) {
            $this->assertSame(1, preg_match('/User-Agent: (b+…)/u', $text, $treffer), 'Gekürzter User-Agent mit „…“ fehlt.');
            $this->assertSame(200, mb_strlen($treffer[1]));
        }
    }

    // AK12
    public function test_fehlender_user_agent_steht_als_unbekannt_da(): void
    {
        $this->anfrage('/dringend/ohne-ua-1', ua: 'Bekannt/1.0');
        $this->anfrage('/dringend/ohne-ua-2', ua: '');

        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('User-Agent: Bekannt/1.0', $this->mailText($this->mail(0)));
        foreach ([$this->mailText($this->mail(1)), $this->telegramText(1)] as $text) {
            $this->assertStringContainsString('User-Agent: unbekannt', $text);
        }
    }

    // AK12
    public function test_fehlende_ip_steht_als_unbekannt_da(): void
    {
        $this->anfrage('/dringend/ohne-ip-1', ip: self::IP);
        $this->anfrage('/dringend/ohne-ip-2', ip: '');

        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('IP: '.self::IP, $this->mailText($this->mail(0)));
        foreach ([$this->mailText($this->mail(1)), $this->telegramText(1)] as $text) {
            $this->assertStringContainsString('IP: unbekannt', $text);
        }
    }

    // AK12
    public function test_ip_und_user_agent_werden_in_der_mail_escaped(): void
    {
        $this->anfrage('/dringend/alt', ua: '<script>alert(1)</script>');

        $this->assertEineMeldung();
        $html = $this->mailHtml();
        $this->assertStringContainsString('User-Agent: &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('User-Agent: <script>alert(1)</script>', $this->mailText($this->mail()), 'Als Text sichtbar.');
    }

    // AK12
    public function test_ip_wird_in_der_mail_escaped(): void
    {
        $this->anfrage('/dringend/alt', ip: '<b>x</b>');

        $this->assertEineMeldung();
        $html = $this->mailHtml();
        $this->assertStringContainsString('IP: &lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    // AK13
    public function test_ip_kuerzen_ist_standardmaessig_aus(): void
    {
        $this->assertFalse($this->konfig()['erfassung']['ip_kuerzen'] ?? null);
        $this->assertTrue($this->konfig(['ALERTS_IP_KUERZEN' => 'true'])['erfassung']['ip_kuerzen'] ?? null);
    }

    /** @return array<string, array{mixed, bool}> */
    public static function kuerzenSchalter(): array
    {
        return [
            'true' => [true, true], 'string true' => ['true', true], 'eins' => ['1', true], 'on' => ['on', true], 'yes' => ['yes', true],
            'false' => [false, false], 'string false' => ['false', false], 'null' => ['0', false], 'off' => ['off', false], 'no' => ['no', false], 'leer' => ['', false],
        ];
    }

    #[DataProvider('kuerzenSchalter')]
    // AK13
    public function test_ip_kuerzen_wird_wie_die_uebrigen_bool_schalter_gewertet(mixed $wert, bool $gekuerzt): void
    {
        config(['alerts.erfassung.ip_kuerzen' => $wert]);

        $this->anfrage('/dringend/alt');

        $this->assertEineMeldung();
        $text = $this->mailText($this->mail());
        $this->assertStringContainsString($gekuerzt ? 'IP: 203.0.113.0' : 'IP: '.self::IP, $text);
        $this->assertSame($gekuerzt, ! str_contains($text, self::IP));
    }

    // AK13
    public function test_ipv4_wird_in_allen_meldungen_auf_den_letzten_block_null_gekuerzt(): void
    {
        config(['alerts.erfassung.ip_kuerzen' => true]);

        $this->anfrage('/dringend/alt');

        foreach ([$this->mailText($this->mail()), $this->telegramText()] as $text) {
            $this->assertStringContainsString('IP: 203.0.113.0', $text);
            $this->assertStringNotContainsString(self::IP, $text);
        }
    }

    // AK13
    public function test_ipv6_wird_auf_die_ersten_64_bit_gekuerzt(): void
    {
        config(['alerts.erfassung.ip_kuerzen' => true]);

        $this->anfrage('/dringend/alt', '2001:db8:1234:5678:9abc::1');

        foreach ([$this->mailText($this->mail()), $this->telegramText()] as $text) {
            $this->assertStringContainsString('IP: 2001:db8:1234:5678::', $text);
            $this->assertStringNotContainsString('9abc', $text);
        }
    }

    // AK13
    public function test_gekuerzte_ip_steht_auch_in_der_403_meldung(): void
    {
        config(['alerts.erfassung.ip_kuerzen' => true]);

        $this->actingAs($this->nutzer())
            ->withServerVariables(['REMOTE_ADDR' => self::IP, 'HTTP_USER_AGENT' => 'Test/1.0'])
            ->get('/verboten')->assertForbidden();

        foreach ([$this->mailText($this->mail()), $this->telegramText()] as $text) {
            $this->assertStringContainsString('IP: 203.0.113.0', $text);
            $this->assertStringNotContainsString(self::IP, $text);
        }
    }

    // ── Randfälle ────────────────────────────────────────────────────────────

    // Randfall 1
    public function test_prozentkodierter_punkt_gilt_als_env_pfad(): void
    {
        $this->anfrage('/%2Eenv');
        $this->anfrage('/%2eenv');
        $this->anfrage('/kontrolle');
        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $this->assertPfadEinmal($text, '/kontrolle');
        foreach (['/.env', '/%2Eenv', '/%2eenv'] as $form) {
            $this->assertPfadFehlt($text, $form);
        }
    }

    // Randfall 1 – Gegenprobe ohne Scanner-Liste
    public function test_prozentkodierter_punkt_ohne_scanner_liste_steht_in_der_sammelmail(): void
    {
        config(['alerts.erfassung.http_404_scanner' => []]);

        $this->anfrage('/%2Eenv');
        $this->sammelmailVersenden();

        $text = $this->sammelText();
        $this->assertSame(1, $this->vorkommen($text, '/.env') + $this->vorkommen($text, '/%2Eenv'), 'Pfad fehlt (dekodiert oder kodiert).');
    }

    // Randfall 2
    public function test_403_hat_kein_sammeln_und_keine_ignorierlisten(): void
    {
        config(['alerts.erfassung.http_404_ignorieren' => ['verboten/*']]);
        foreach (range(1, 8) as $i) {
            Route::middleware('web')->get("/verboten/{$i}", static fn () => abort(403));
        }
        Route::middleware('web')->get('/config.env', static fn () => abort(403));

        $this->actingAs($this->nutzer())->withServerVariables(['REMOTE_ADDR' => self::IP, 'HTTP_USER_AGENT' => 'Test/1.0']);
        foreach (range(1, 8) as $i) {
            $this->get("/verboten/{$i}")->assertForbidden();
            $this->travel(1)->seconds();
        }
        $this->get('/config.env')->assertForbidden();

        $this->assertCount(9, $this->mails());
        $this->assertCount(9, $this->telegramAnfragen());
        foreach ($this->mails() as $mail) {
            $this->assertStringContainsString('Quelle: 403', $this->mailText($mail));
        }
        $this->assertStringContainsString('IP: '.self::IP, $this->mailText($this->mail(8)));
    }

    // Randfall 5
    public function test_nicht_kuerzbare_ip_steht_beim_kuerzen_als_unbekannt_da(): void
    {
        config(['alerts.erfassung.ip_kuerzen' => true]);

        $this->anfrage('/dringend/ungueltig-1', '198.51.100.9');
        $this->anfrage('/dringend/ungueltig-2', 'keine-ip');

        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('IP: 198.51.100.0', $this->mailText($this->mail(0)), 'Gegenprobe: gültige IP wird gekürzt.');
        foreach ([$this->mailText($this->mail(1)), $this->telegramText(1)] as $text) {
            $this->assertStringContainsString('IP: unbekannt', $text);
            $this->assertStringNotContainsString('IP: keine-ip', $text);
        }
    }

    // Randfall 6
    public function test_gewoehnliche_seitenpfade_werden_weiter_gemeldet(): void
    {
        $this->pruefeSammelmail([], ['/wp-tipps', '/kontakt', '/umwelt-graphik']);
    }

    // ── Sitemap-Scanner (#946) ───────────────────────────────────────────────

    // AK18
    public function test_sitemap_scanner_pfade_aus_dem_paket_standard_werden_nicht_gemeldet(): void
    {
        // Gegenprobe: die echte Sitemap und ein normaler Pfad werden gemeldet.
        $this->pruefeSammelmail(self::SITEMAP_SCANNER_PFADE, ['/sitemap.xml', '/sitemap-seite']);
    }

    // AK18
    public function test_sitemap_scanner_muster_stehen_in_der_scanner_liste(): void
    {
        // Quelle ändern: ohne Scanner-Liste wird derselbe Pfad gemeldet.
        config(['alerts.erfassung.http_404_scanner' => []]);

        $this->pruefeSammelmail([], ['/wp-sitemap.xml']);
    }

    // AK19
    public function test_weitere_scanner_pfade_aus_dem_paket_standard_werden_nicht_gemeldet(): void
    {
        // Gegenprobe: ähnliche, aber echte Pfade der App werden gemeldet.
        $this->pruefeSammelmail(self::WEITERE_SCANNER_PFADE, ['/js/app.js', '/assets/config.json', '/livewire/livewire.js', '/language/de']);
    }

    // AK19
    public function test_weitere_scanner_muster_stehen_in_der_scanner_liste(): void
    {
        config(['alerts.erfassung.http_404_scanner' => []]);

        $this->pruefeSammelmail([], ['/_kit/mail-schutz.js.map']);
    }

    // AK20
    public function test_konfig_sonden_aus_dem_paket_standard_werden_nicht_gemeldet(): void
    {
        // Gegenprobe: ähnliche, aber echte Pfade der App werden gemeldet.
        $this->pruefeSammelmail(self::KONFIG_SONDEN, ['/js/env.js', '/build/manifest.json', '/assets/js/auth.js', '/.well-known/security.txt']);
    }

    // AK20
    public function test_konfig_sonden_stehen_in_der_scanner_liste(): void
    {
        config(['alerts.erfassung.http_404_scanner' => []]);

        $this->pruefeSammelmail([], ['/runtime-config.json']);
    }

    // AK21
    public function test_weitere_konfig_sonden_werden_nur_im_wurzelpfad_nicht_gemeldet(): void
    {
        $this->pruefeSammelmail(
            self::WEITERE_KONFIG_SONDEN,
            ['/api/openapi.json', '/assets/env-config.js', '/app/storage/logs/laravel.log', '/storage/bild.jpg'],
        );
    }
}
