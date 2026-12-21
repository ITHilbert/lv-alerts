<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;
use ITHilbert\Alerts\Infrastructure\Ntfy\NtfyKanal;
use ITHilbert\Alerts\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** push-kanaele: Kanal ntfy (AK1, AK2) und der Push-Text ohne Personenbezug (AK8, ntfy-Seite). */
final class NtfyKanalTest extends TestCase
{
    /** @param array<string, scalar|null> $details */
    private function melde(string $schluessel = 'ntfy.eins', string $titel = 'Datenbank weg', ?string $fehlertext = null, array $details = []): void
    {
        $this->app->make(AlertReporter::class)->melde(new Meldung(schluessel: $schluessel, titel: $titel, fehlertext: $fehlertext, details: $details));
    }

    // AK1
    public function test_sendet_genau_einen_post_mit_body_und_headern(): void
    {
        $this->ntfyEinrichten();
        config(['alerts.ntfy.url' => self::NTFY_URL.'/']);

        $this->melde();

        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertCount(0, $this->mails());
        $this->assertCount(0, $this->telegramAnfragen());

        $anfrage = $this->ntfyAnfragen()[0];
        $this->assertSame('POST', $anfrage->method());
        $this->assertSame(self::NTFY_URL.'/'.self::NTFY_TOPIC, $anfrage->url());
        $this->assertStringContainsString('Datenbank weg', $anfrage->body());
        $this->assertStringContainsString('ntfy.eins', $anfrage->body());
        $this->assertSame(['Bearer '.self::NTFY_TOKEN], $anfrage->header('Authorization'));
        $this->assertSame(['[Testprojekt] Datenbank weg'], $anfrage->header('Title'));
        $this->assertSame(['default'], $anfrage->header('Priority'));
        $this->assertSame(['warning'], $anfrage->header('Tags'));
        // Randfall Click: der Freigabe-Link aus dem Text.
        $this->assertSame([$this->freigabeLinkAus($anfrage->body())], $anfrage->header('Click'));
    }

    // AK1
    public function test_prioritaet_und_tags_kommen_aus_der_konfiguration(): void
    {
        $this->ntfyEinrichten();
        config(['alerts.ntfy.prioritaet' => 'urgent', 'alerts.ntfy.tags' => 'rotating_light,skull']);

        $this->melde();

        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertSame(['urgent'], $this->ntfyAnfragen()[0]->header('Priority'));
        $this->assertSame(['rotating_light,skull'], $this->ntfyAnfragen()[0]->header('Tags'));
    }

    /**
     * Guzzle-Optionen des ntfy-Aufrufs. Der Fake der TestCase sieht nur den Request; deshalb läuft der Adapter
     * gegen eine eigene Factory, deren Stub-Callback als zweiten Parameter die Optionen erhält.
     *
     * @return array<string, mixed>
     */
    private function ntfyOptionen(): array
    {
        $optionen = null;
        $http = new Factory;
        $http->fake(static function (Request $r, array $o) use (&$optionen) {
            $optionen = $o;

            return Http::response('', 200);
        });

        (new NtfyKanal($http, $this->app->make(Repository::class)))->sende('Titel', 'Text', 'https://example.org/x');

        $this->assertIsArray($optionen, 'Der ntfy-Aufruf ging nicht raus.');

        return $optionen;
    }

    // Randfall 2: die Timeouts kommen aus der Konfiguration und erreichen den HTTP-Client
    public function test_timeouts_aus_der_konfiguration_erreichen_den_ntfy_aufruf(): void
    {
        $this->ntfyEinrichten();
        config(['alerts.ntfy.timeout' => 7, 'alerts.ntfy.connect_timeout' => 2]);

        $optionen = $this->ntfyOptionen();

        $this->assertEquals(7, $optionen['timeout'] ?? null);
        $this->assertEquals(2, $optionen['connect_timeout'] ?? null);
    }

    // Randfall 2: Gegenprobe, andere Werte ergeben andere Optionen
    public function test_andere_timeouts_ergeben_andere_optionen(): void
    {
        $this->ntfyEinrichten();
        config(['alerts.ntfy.timeout' => 11, 'alerts.ntfy.connect_timeout' => 4]);

        $optionen = $this->ntfyOptionen();

        $this->assertEquals(11, $optionen['timeout'] ?? null);
        $this->assertEquals(4, $optionen['connect_timeout'] ?? null);
    }

    /** @return array<string, array{string|null}> */
    public static function kein_token(): array
    {
        return ['nicht gesetzt' => [null], 'leer' => ['']];
    }

    // AK1
    #[DataProvider('kein_token')]
    public function test_ohne_token_fehlt_der_authorization_header(?string $token): void
    {
        $this->ntfyEinrichten();
        config(['alerts.ntfy.token' => $token]);

        $this->melde();

        // Gegenprobe: die Nachricht ging raus, nur der Header fehlt.
        $this->assertCount(1, $this->ntfyAnfragen());
        $this->assertFalse($this->ntfyAnfragen()[0]->hasHeader('Authorization'));
    }

    // Randfall: Kopfzeilen ohne Zeilenumbruch
    public function test_titel_mit_umbruechen_wird_zu_einer_kopfzeile(): void
    {
        $this->ntfyEinrichten();

        $this->melde(titel: "Zeile eins\r\nZeile zwei\nZeile drei");

        $this->assertCount(1, $this->ntfyAnfragen());
        $titel = $this->ntfyAnfragen()[0]->header('Title');
        $this->assertSame(['[Testprojekt] Zeile eins Zeile zwei Zeile drei'], $titel);
    }

    // Randfall: Timeouts stehen in der Konfiguration (die Nutzung beim Aufruf ist über den Fake nicht sichtbar)
    public function test_standardwerte_der_ntfy_konfiguration(): void
    {
        $this->assertSame(5, (int) config('alerts.ntfy.timeout'));
        $this->assertSame(3, (int) config('alerts.ntfy.connect_timeout'));
        $this->assertSame('default', config('alerts.ntfy.prioritaet'));
        $this->assertSame('warning', config('alerts.ntfy.tags'));
        $this->assertFalse((bool) config('alerts.ntfy.fehlertext'));
    }

    /** @return array<string, array{string, string|null}> */
    public static function unvollstaendig(): array
    {
        return [
            'url nicht gesetzt' => ['url', null],
            'url leer' => ['url', ''],
            'topic nicht gesetzt' => ['topic', null],
            'topic leer' => ['topic', ''],
        ];
    }

    // AK2
    #[DataProvider('unvollstaendig')]
    public function test_ohne_url_oder_topic_wird_ntfy_still_uebersprungen(string $feld, ?string $wert): void
    {
        $this->ntfyEinrichten('ntfy,mail');
        config(["alerts.ntfy.{$feld}" => $wert]);

        $this->melde();

        // Gegenprobe: die Meldung wurde verarbeitet (Mail), nur ntfy blieb aus.
        $this->assertCount(1, $this->mails());
        $this->assertCount(0, $this->ntfyAnfragen());
        $this->assertCount(0, $this->logsMitLevel('warning'), 'Der Kanal soll still bleiben: '.$this->logText());

        // Gegenprobe: vollständig eingerichtet geht dieselbe Meldung an ntfy.
        $this->ntfyEinrichten('ntfy,mail');
        $this->melde('ntfy.zwei');
        $this->assertCount(1, $this->ntfyAnfragen());
    }

    // AK8
    public function test_push_text_enthaelt_weder_url_noch_details_aber_die_uebrigen_angaben(): void
    {
        $this->ntfyEinrichten('ntfy,telegram');

        $this->melde(details: ['kunde' => 'DETAIL-WERT-4711']);
        config(['alerts.erfassung.http_404_dringend' => ['geheimer-pfad-xyz']]); // sofortige 404-Meldung (404-sammelmail AK11)
        $this->get('/geheimer-pfad-xyz', ['Referer' => 'http://localhost/start'])->assertNotFound();

        // Gegenprobe: Telegram (unverändert) enthält Details bzw. URL; Aufbau greift.
        $this->assertCount(2, $this->ntfyAnfragen());
        $this->assertStringContainsString('DETAIL-WERT-4711', $this->telegramText(0));
        $this->assertMatchesRegularExpression('#^URL: https?://[^/\s]+/geheimer-pfad-xyz$#m', $this->telegramText(1));

        foreach ([0, 1] as $i) {
            $this->assertStringNotContainsString('DETAIL-WERT-4711', $this->ntfyBody($i));
            // Der Pfad steckt zwar im Fingerabdruck der 404, die URL selbst nicht.
            $this->assertDoesNotMatchRegularExpression('#https?://[^/\s]+/geheimer-pfad-xyz#', $this->ntfyBody($i));
            $this->assertDoesNotMatchRegularExpression('/^URL:/mi', $this->ntfyBody($i));
        }

        $body = $this->ntfyBody(0);
        $this->assertStringContainsString('Testprojekt', $body);
        $this->assertStringContainsString('testing', $body);
        $this->assertStringContainsString('ntfy.eins', $body);
        $this->assertMatchesRegularExpression('/20\.10\.2026|2026-10-20/', $body);
        $this->assertNotSame('', $this->freigabeLinkAus($body));
    }

    // AK8
    public function test_push_text_nennt_ort_und_wiederholungen(): void
    {
        $this->ntfyEinrichten();

        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->meldeException($this->ausnahme());
        $this->travel(25)->hours();
        $this->meldeException($this->ausnahme());

        $this->assertCount(2, $this->ntfyAnfragen());
        $this->assertMatchesRegularExpression('/TestCase\.php:\d+/', $this->ntfyBody(0));
        $this->assertStringContainsString('2×', $this->ntfyBody(1));
        $this->assertStringNotContainsString('×', $this->ntfyBody(0));
    }

    // AK8
    public function test_fehlertext_steht_nur_bei_eingeschalteter_option(): void
    {
        $this->ntfyEinrichten();

        $this->melde('ntfy.aus', fehlertext: 'FEHLERTEXT-GEHEIM');
        $this->assertCount(1, $this->ntfyAnfragen());
        // einzelwort: Marker-Text, steht sonst nie im Push-Text
        $this->assertStringNotContainsString('FEHLERTEXT-GEHEIM', $this->ntfyBody(0));

        // Gegenprobe: mit Option steht er drin.
        config(['alerts.ntfy.fehlertext' => true]);
        $this->melde('ntfy.an', fehlertext: 'FEHLERTEXT-GEHEIM');
        $this->assertCount(2, $this->ntfyAnfragen());
        $this->assertStringContainsString('FEHLERTEXT-GEHEIM', $this->ntfyBody(1));
    }
}
