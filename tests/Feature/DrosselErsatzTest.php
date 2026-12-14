<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Cache\Repository;
use ITHilbert\Alerts\Application\Drosselung;
use ITHilbert\Alerts\Tests\Fakes\KaputterCacheStore;
use ITHilbert\Alerts\Tests\LadeKonfig;
use ITHilbert\Alerts\Tests\TestCase;

/** Drosselung mit Ersatz-Sperre bei Cache-Ausfall (#3342), Spec `.project/features/drossel-ersatz/spec.md`. */
final class DrosselErsatzTest extends TestCase
{
    use LadeKonfig;

    private string $ersatz;

    /** Pfad unter einer vorhandenen Datei: dort kann kein Verzeichnis entstehen. */
    private ?string $blockierDatei = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Frisches Verzeichnis außerhalb des Projekts; bewusst nicht angelegt (AK5 prüft „nicht angelegt“).
        $this->ersatz = sys_get_temp_dir().'/alerts-ersatz-test-'.bin2hex(random_bytes(6));
        config(['alerts.drosselung.ersatz_pfad' => $this->ersatz]);
    }

    protected function tearDown(): void
    {
        $this->loeschen($this->ersatz);
        if ($this->blockierDatei !== null && is_file($this->blockierDatei)) {
            unlink($this->blockierDatei);
        }

        parent::tearDown();
    }

    // ── Helfer ───────────────────────────────────────────────────────────────

    private function kaputtenStoreEinrichten(): void
    {
        $this->app['cache']->extend('kaputt', static fn (): Repository => new Repository(new KaputterCacheStore));
        config(['cache.stores.kaputt' => ['driver' => 'kaputt'], 'alerts.drosselung.store' => 'kaputt']);
    }

    /** Wie im Vorfall: `database`-Store, dessen Verbindung nicht zustande kommt. */
    private function datenbankStoreOhneVerbindung(): void
    {
        config([
            'database.connections.weg' => [
                'driver' => 'sqlite',
                'database' => $this->ersatz.'-gibt-es-nicht/datenbank.sqlite',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'cache.stores.dbweg' => ['driver' => 'database', 'connection' => 'weg', 'table' => 'cache', 'lock_connection' => 'weg'],
            'alerts.drosselung.store' => 'dbweg',
        ]);
    }

    private function gesunderStore(): void
    {
        config(['alerts.drosselung.store' => 'array']);
    }

    private function ersatzPfadNichtBeschreibbar(): void
    {
        $this->blockierDatei = $this->ersatz.'-datei';
        file_put_contents($this->blockierDatei, 'x');
        config(['alerts.drosselung.ersatz_pfad' => $this->blockierDatei.'/drosselung']);
    }

    /** @return list<string> */
    private function ersatzDateien(): array
    {
        if (! is_dir($this->ersatz)) {
            return [];
        }

        $dateien = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->ersatz, \FilesystemIterator::SKIP_DOTS)) as $datei) {
            $dateien[] = $datei->getPathname();
        }

        return $dateien;
    }

    private function loeschen(string $pfad): void
    {
        if (! is_dir($pfad)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pfad, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $eintrag) {
            $eintrag->isDir() ? rmdir($eintrag->getPathname()) : unlink($eintrag->getPathname());
        }
        rmdir($pfad);
    }

    // ── AK1 ──────────────────────────────────────────────────────────────────

    // AK1 — realistisch: database-Store ohne erreichbare Datenbank
    public function test_ak1_bei_datenbank_store_ohne_verbindung_geht_bei_50_gleichen_ausnahmen_hoechstens_eine_meldung_je_kanal_raus(): void
    {
        $this->datenbankStoreOhneVerbindung();

        for ($i = 0; $i < 50; $i++) {
            $this->meldeException($this->ausnahme());
        }

        $this->assertEineMeldung();
    }

    // AK1 — Store, der bei jedem Zugriff wirft
    public function test_ak1_bei_kaputtem_store_geht_bei_50_gleichen_ausnahmen_hoechstens_eine_meldung_je_kanal_raus(): void
    {
        $this->kaputtenStoreEinrichten();

        for ($i = 0; $i < 50; $i++) {
            $this->meldeException($this->ausnahme());
        }

        $this->assertEineMeldung();
    }

    // ── AK2 ──────────────────────────────────────────────────────────────────

    // AK2
    public function test_ak2_nach_ablauf_der_sperre_kommt_ueber_die_ersatz_sperre_eine_sammelmeldung(): void
    {
        $this->kaputtenStoreEinrichten();

        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());

        $this->travel(25)->hours();
        $this->meldeException($this->ausnahme());

        $this->assertCount(2, $this->mails());
        $this->assertStringNotContainsString('seit letzter Meldung', $this->mailText($this->mail(0)));
        $this->assertStringContainsString('2× seit letzter Meldung', $this->mailText($this->mail(1)));
        $this->assertStringContainsString('2× seit letzter Meldung', $this->telegramText(1));
    }

    // AK2 — Sperrdauer aus ALERTS_SPERRE_STUNDEN gilt auch für die Ersatz-Sperre
    public function test_ak2_ersatz_sperre_haelt_die_eingestellte_sperrdauer_ein(): void
    {
        $this->kaputtenStoreEinrichten();
        config(['alerts.drosselung.sperre_stunden' => 2]);

        $this->meldeException($this->ausnahme());
        $this->travel(1)->hours();
        $this->meldeException($this->ausnahme());
        $this->assertCount(1, $this->mails(), 'Innerhalb der Sperre gedrosselt.');

        $this->travel(2)->hours();
        $this->meldeException($this->ausnahme());
        $this->assertCount(2, $this->mails(), 'Nach Ablauf wieder gemeldet.');
    }

    // ── AK4 ──────────────────────────────────────────────────────────────────

    // AK4
    public function test_ak4_ersatz_pfad_hat_standard_unter_storage_framework_und_ist_per_env_aenderbar(): void
    {
        $this->assertSame(storage_path('framework/alerts-drosselung'), $this->konfig()['drosselung']['ersatz_pfad'] ?? null);
        $this->assertSame('/var/eigener/pfad', $this->konfig(['ALERTS_ERSATZ_PFAD' => '/var/eigener/pfad'])['drosselung']['ersatz_pfad'] ?? null);
    }

    // AK4
    public function test_ak4_ersatz_sperre_schreibt_in_den_eingestellten_pfad(): void
    {
        $this->kaputtenStoreEinrichten();

        $this->meldeException($this->ausnahme());

        $this->assertNotSame([], $this->ersatzDateien(), 'Die Ersatz-Sperre liegt im Pfad aus alerts.drosselung.ersatz_pfad.');
    }

    // ── AK5 ──────────────────────────────────────────────────────────────────

    // AK5
    public function test_ak5_bei_gesundem_store_wird_die_ersatz_sperre_nicht_beschrieben(): void
    {
        $this->gesunderStore();

        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->app->make(Drosselung::class)->zaehleImFenster('404.quelle', '/a', 60, 5);
        $this->artisan('alerts:reset', ['--all' => true])->assertExitCode(0);

        $this->assertEineMeldung();
        $this->assertSame([], $this->ersatzDateien());

        // Gegenprobe: derselbe Aufbau schreibt, sobald der Store ausfällt.
        $this->kaputtenStoreEinrichten();
        $this->meldeException($this->andereAusnahme());
        $this->assertNotSame([], $this->ersatzDateien());
    }

    // ── AK6 ──────────────────────────────────────────────────────────────────

    // AK6
    public function test_ak6_scheitert_auch_die_ersatz_sperre_geht_jede_meldung_raus_und_eine_warnung_ins_log(): void
    {
        $this->kaputtenStoreEinrichten();
        $this->ersatzPfadNichtBeschreibbar();

        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());

        $this->assertCount(3, $this->mails());
        $this->assertCount(3, $this->telegramAnfragen());
        $this->assertNotSame([], $this->logsMitLevel('warning'));
    }

    // ── AK7 ──────────────────────────────────────────────────────────────────

    // AK7
    public function test_ak7_reset_mit_fingerabdruck_hebt_die_ersatz_sperre_auf(): void
    {
        $this->kaputtenStoreEinrichten();
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->assertCount(1, $this->mails(), 'Gegenprobe: die Ersatz-Sperre greift.');
        $fingerabdruck = $this->fingerabdruckAus($this->mailText($this->mail()));

        $this->gesunderStore();
        $this->artisan('alerts:reset', ['fingerabdruck' => $fingerabdruck])->assertExitCode(0);

        $this->kaputtenStoreEinrichten();
        $this->meldeException($this->ausnahme());

        $this->assertCount(2, $this->mails());
    }

    // AK7
    public function test_ak7_reset_all_hebt_die_ersatz_sperren_auf(): void
    {
        $this->kaputtenStoreEinrichten();
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->andereAusnahme());
        $this->meldeException($this->ausnahme());
        $this->assertCount(2, $this->mails(), 'Gegenprobe: die Ersatz-Sperre greift.');

        $this->gesunderStore();
        $this->artisan('alerts:reset', ['--all' => true])->assertExitCode(0);

        $this->kaputtenStoreEinrichten();
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->andereAusnahme());

        $this->assertCount(4, $this->mails());
    }

    // AK7 — Fehler in der Ersatz-Sperre bricht den Befehl nicht ab
    public function test_ak7_reset_laeuft_durch_wenn_die_ersatz_sperre_nicht_erreichbar_ist(): void
    {
        $this->gesunderStore();
        $this->meldeException($this->ausnahme());
        $fingerabdruck = $this->fingerabdruckAus($this->mailText($this->mail()));
        $this->ersatzPfadNichtBeschreibbar();

        $this->artisan('alerts:reset', ['fingerabdruck' => $fingerabdruck])->assertExitCode(0);
        $this->artisan('alerts:reset', ['--all' => true])->assertExitCode(0);
        $this->meldeException($this->ausnahme());

        $this->assertCount(2, $this->mails(), 'Die Sperre im gesunden Store ist trotzdem aufgehoben.');
    }
}
