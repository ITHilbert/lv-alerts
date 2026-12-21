<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Contracts\Postfach;
use ITHilbert\Alerts\Domain\Meldung;
use ITHilbert\Alerts\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** push-kanaele: Kanal datenbank, Postfach abholen per Anwendungsfall und HTTP (AK3, AK4, AK5, AK8 Postfach-Seite). */
final class PostfachTest extends TestCase
{
    private const TOKEN_POSTFACH = 'postfach-token-geheim';

    private const PFAD = '/alerts/postfach/abholen';

    private const FELDER = ['id', 'projekt', 'umgebung', 'quelle', 'titel', 'text', 'fingerabdruck', 'erstellt'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->run();
        config(['alerts.channels' => 'datenbank']);
    }

    /** @param array<string, scalar|null> $details */
    private function melde(string $schluessel = 'pf.eins', string $titel = 'Titel eins', ?string $fehlertext = null, array $details = []): void
    {
        $this->app->make(AlertReporter::class)->melde(new Meldung(schluessel: $schluessel, titel: $titel, fehlertext: $fehlertext, details: $details));
    }

    /** Legt eine Zeile direkt an; `$minuten` bestimmt die Reihenfolge. */
    private function zeile(string $titel, int $minuten, ?string $zugestellt = null): int
    {
        return (int) DB::table('alerts_postfach')->insertGetId([
            'projekt' => 'Testprojekt',
            'umgebung' => 'testing',
            'quelle' => 'Meldung',
            'titel' => $titel,
            'text' => 'Text '.$titel,
            'fingerabdruck' => 'fp.'.strtolower($titel),
            'zugestellt_am' => $zugestellt,
            'created_at' => now()->subMinutes(100 - $minuten)->toDateTimeString(),
        ]);
    }

    /** @return list<string> */
    private function titel(mixed $liste): array
    {
        return array_values(array_map(
            static fn (mixed $z): string => (string) (is_array($z) ? $z['titel'] : $z->titel),
            collect($liste)->all(),
        ));
    }

    private function offene(): int
    {
        return DB::table('alerts_postfach')->whereNull('zugestellt_am')->count();
    }

    // ── AK3 ──────────────────────────────────────────────────────────────────

    // AK3
    public function test_meldung_landet_als_offene_zeile_im_postfach(): void
    {
        $this->melde();

        $this->assertTrue(Schema::hasColumns('alerts_postfach', ['id', 'projekt', 'umgebung', 'quelle', 'titel', 'text', 'fingerabdruck', 'zugestellt_am', 'created_at']));
        $zeilen = DB::table('alerts_postfach')->get();
        $this->assertCount(1, $zeilen);
        $zeile = $zeilen[0];
        $this->assertSame('Testprojekt', $zeile->projekt);
        $this->assertSame('testing', $zeile->umgebung);
        $this->assertSame('Titel eins', $zeile->titel);
        $this->assertSame('pf.eins', $zeile->fingerabdruck);
        $this->assertNotSame('', (string) $zeile->quelle);
        $this->assertStringContainsString('Titel eins', (string) $zeile->text);
        $this->assertNull($zeile->zugestellt_am);
        $this->assertNotNull($zeile->created_at);

        // Gegenprobe: ohne `datenbank` in den Kanälen entsteht keine Zeile, obwohl die Meldung verarbeitet wird.
        config(['alerts.channels' => 'mail']);
        $this->melde('pf.zwei');
        $this->assertCount(1, $this->mails());
        $this->assertSame(1, DB::table('alerts_postfach')->count());
    }

    // ── AK4 ──────────────────────────────────────────────────────────────────

    // AK4
    public function test_abholen_liefert_offene_zeilen_aelteste_zuerst_und_markiert_sie(): void
    {
        $a = $this->zeile('A', 1);
        $b = $this->zeile('B', 2, '2026-10-19 10:00:00');
        $this->zeile('C', 3);
        $postfach = $this->app->make(Postfach::class);

        $erste = $postfach->abholen();

        $this->assertSame(['A', 'C'], $this->titel($erste));
        $this->assertSame(0, $this->offene());
        $this->assertSame('2026-10-19 10:00:00', (string) DB::table('alerts_postfach')->where('id', $b)->value('zugestellt_am'));
        $this->assertNotNull(DB::table('alerts_postfach')->where('id', $a)->value('zugestellt_am'));
        $this->assertSame([], $this->titel($postfach->abholen()));
    }

    // AK4
    public function test_abholen_beachtet_das_limit_und_liefert_nichts_doppelt(): void
    {
        $this->zeile('A', 1);
        $this->zeile('B', 2);
        $this->zeile('C', 3);
        $postfach = $this->app->make(Postfach::class);

        $this->assertSame(['A', 'B'], $this->titel($postfach->abholen(2)));
        $this->assertSame(1, $this->offene());
        $this->assertSame(['C'], $this->titel($postfach->abholen(2)));
        $this->assertSame([], $this->titel($postfach->abholen(2)));
    }

    // ── AK5 ──────────────────────────────────────────────────────────────────

    /** @param array<string, string> $header */
    private function abholen(array $header = []): TestResponse
    {
        return $this->postJson(self::PFAD, [], $header);
    }

    // AK5
    public function test_abholen_per_http_mit_token_liefert_json_und_markiert(): void
    {
        config(['alerts.postfach.token' => self::TOKEN_POSTFACH]);
        $this->zeile('A', 1);
        $this->zeile('B', 2);

        $antwort = $this->abholen(['Authorization' => 'Bearer '.self::TOKEN_POSTFACH]);

        $antwort->assertOk()->assertJsonCount(2, 'nachrichten')->assertJsonStructure(['nachrichten' => ['*' => self::FELDER]]);
        $this->assertSame(['A', 'B'], array_column($antwort->json('nachrichten'), 'titel'));
        $this->assertSame(0, $this->offene());

        $this->abholen(['Authorization' => 'Bearer '.self::TOKEN_POSTFACH])->assertOk()->assertExactJson(['nachrichten' => []]);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function falsche_anmeldung(): array
    {
        return [
            'ohne Header' => [[]],
            'falscher Token' => [['Authorization' => 'Bearer falsch']],
            'leerer Bearer' => [['Authorization' => 'Bearer ']],
            'Token ohne Bearer' => [['Authorization' => self::TOKEN_POSTFACH]],
        ];
    }

    // AK5
    /** @param array<string, string> $header */
    #[DataProvider('falsche_anmeldung')]
    public function test_ohne_oder_mit_falschem_token_401_und_nichts_wird_markiert(array $header): void
    {
        config(['alerts.postfach.token' => self::TOKEN_POSTFACH]);
        $this->zeile('A', 1);

        $this->abholen($header)->assertUnauthorized();

        $this->assertSame(1, $this->offene());
        // Gegenprobe: Route erreichbar, mit richtigem Token kommt die Zeile.
        $this->abholen(['Authorization' => 'Bearer '.self::TOKEN_POSTFACH])->assertOk()->assertJsonCount(1, 'nachrichten');
    }

    /** @return array<string, array{string|null}> */
    public static function kein_token(): array
    {
        return ['nicht gesetzt' => [null], 'leer' => ['']];
    }

    // AK5
    #[DataProvider('kein_token')]
    public function test_ohne_konfigurierten_token_ist_die_route_aus(?string $token): void
    {
        config(['alerts.postfach.token' => $token]);
        $this->zeile('A', 1);

        $this->abholen(['Authorization' => 'Bearer '])->assertNotFound();
        $this->abholen()->assertNotFound();
        $this->abholen(['Authorization' => 'Bearer irgendwas'])->assertNotFound();
        $this->assertSame(1, $this->offene());

        // Gegenprobe: mit gesetztem Token ist dieselbe Route da.
        config(['alerts.postfach.token' => self::TOKEN_POSTFACH]);
        $this->abholen(['Authorization' => 'Bearer '.self::TOKEN_POSTFACH])->assertOk();
    }

    // AK5 – Randfall: nur POST
    public function test_abholen_ist_nur_per_post_erreichbar(): void
    {
        config(['alerts.postfach.token' => self::TOKEN_POSTFACH]);
        $this->zeile('A', 1);

        $this->getJson(self::PFAD, ['Authorization' => 'Bearer '.self::TOKEN_POSTFACH])->assertStatus(405);
        $this->assertSame(1, $this->offene());
        $this->abholen(['Authorization' => 'Bearer '.self::TOKEN_POSTFACH])->assertOk();
    }

    // AK5 – „die Route ist gedrosselt“
    public function test_abholen_ist_gedrosselt(): void
    {
        config(['alerts.postfach.token' => self::TOKEN_POSTFACH]);

        $codes = [];
        for ($i = 0; $i < 60 && ! in_array(429, $codes, true); $i++) {
            $codes[] = $this->abholen(['Authorization' => 'Bearer falsch'])->getStatusCode();
        }

        $this->assertSame(401, $codes[0], 'Aufbau: Route erreichbar und ablehnend.');
        $this->assertContains(429, $codes, 'Keine Drosselung innerhalb von 60 Aufrufen.');
    }

    // ── AK8 (Postfach) ───────────────────────────────────────────────────────

    // AK8
    public function test_postfach_text_enthaelt_weder_url_noch_details_aber_die_uebrigen_angaben(): void
    {
        config(['alerts.channels' => 'datenbank,telegram']);

        $this->melde(details: ['kunde' => 'DETAIL-WERT-4711']);
        config(['alerts.erfassung.http_404_dringend' => ['geheimer-pfad-xyz']]); // sofortige 404-Meldung (404-sammelmail AK11)
        $this->get('/geheimer-pfad-xyz', ['Referer' => 'http://localhost/start'])->assertNotFound();

        // Gegenprobe: Telegram enthält Details bzw. URL.
        $this->assertStringContainsString('DETAIL-WERT-4711', $this->telegramText(0));
        $this->assertMatchesRegularExpression('#^URL: https?://[^/\s]+/geheimer-pfad-xyz$#m', $this->telegramText(1));

        $texte = DB::table('alerts_postfach')->orderBy('id')->pluck('text')->all();
        $this->assertCount(2, $texte);
        foreach ($texte as $text) {
            $this->assertStringNotContainsString('DETAIL-WERT-4711', $text);
            $this->assertDoesNotMatchRegularExpression('#https?://[^/\s]+/geheimer-pfad-xyz#', $text);
            $this->assertDoesNotMatchRegularExpression('/^URL:/mi', $text);
        }
        $this->assertStringContainsString('Testprojekt', $texte[0]);
        $this->assertStringContainsString('testing', $texte[0]);
        $this->assertStringContainsString('pf.eins', $texte[0]);
        $this->assertMatchesRegularExpression('/20\.10\.2026|2026-10-20/', $texte[0]);
        $this->assertNotSame('', $this->freigabeLinkAus($texte[0]));
    }

    // AK8
    public function test_postfach_text_nennt_ort_und_wiederholungen(): void
    {
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->travel(25)->hours();
        $this->meldeException($this->ausnahme());

        $texte = DB::table('alerts_postfach')->orderBy('id')->pluck('text')->all();
        $this->assertCount(2, $texte);
        $this->assertMatchesRegularExpression('/TestCase\.php:\d+/', $texte[0]);
        $this->assertStringContainsString('2×', $texte[1]);
        $this->assertStringNotContainsString('×', $texte[0]);
    }

    // AK8
    public function test_postfach_fehlertext_nur_bei_eingeschalteter_option(): void
    {
        $this->melde('pf.aus', fehlertext: 'FEHLERTEXT-GEHEIM');
        // einzelwort: Marker-Text, steht sonst nie im Push-Text
        $this->assertStringNotContainsString('FEHLERTEXT-GEHEIM', (string) DB::table('alerts_postfach')->value('text'));

        // Gegenprobe: mit Option steht er drin.
        config(['alerts.datenbank.fehlertext' => true]);
        $this->melde('pf.an', fehlertext: 'FEHLERTEXT-GEHEIM');
        $this->assertStringContainsString('FEHLERTEXT-GEHEIM', (string) DB::table('alerts_postfach')->orderByDesc('id')->value('text'));
    }
}
