<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ITHilbert\Alerts\Tests\Fakes\MeldenderJob;
use ITHilbert\Alerts\Tests\TestCase;
use ITHilbert\Alerts\Tests\VersandHilfen;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/** versand-nach-antwort AK1–AK4, AK9 (#4620): In der Web-Anfrage geht die Meldung erst nach der Antwort raus. */
final class VersandNachAntwortTest extends TestCase
{
    use VersandHilfen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kanalEinrichten();
    }

    protected function tearDown(): void
    {
        MeldenderJob::$nachRuecksprung = null;

        parent::tearDown();
    }

    // ── AK1 ──────────────────────────────────────────────────────────────────

    /** @return array<string, array{string, int, string}> Pfad, Status, Quelle */
    public static function quellen(): array
    {
        return [
            '404 dringend' => ['/impressum', 404, '404'],
            '403 angemeldet' => ['/verboten', 403, '403'],
            'Exception' => ['/kaputt', 500, 'Exception'],
            'Log::critical' => ['/kritisch', 200, 'Log'],
            'Port' => ['/melden', 200, 'Meldung'],
        ];
    }

    // AK1
    #[DataProvider('quellen')]
    public function test_ak1_antwort_ist_fertig_bevor_der_kanal_gerufen_wird(string $pfad, int $status, string $quelle): void
    {
        config(['alerts.channels' => 'mail,telegram']);
        $this->actingAs((new User)->forceFill(['id' => 42, 'name' => 'Erika', 'email' => 'e@example.com']));

        $abschliessen = $this->antworte($pfad);

        $this->assertCount(0, $this->kanal->versuche, 'Mail ging raus, bevor die Antwort fertig war.');
        $this->assertCount(0, $this->telegramAnfragen(), 'Telegram wurde gerufen, bevor die Antwort fertig war.');

        $this->assertSame($status, $abschliessen()->getStatusCode());

        $this->assertCount(1, $this->mails('schaltbar'));
        $this->assertCount(1, $this->telegramAnfragen());
        $this->assertStringContainsString('Quelle: '.$quelle, $this->mailText($this->mail(0, 'schaltbar')));
    }

    // AK1: Exception aus einer globalen Middleware, also bevor eine Route bekannt ist (eigener Prozess, nicht „in console“)
    public function test_ak1_fehler_vor_dem_routing_wird_nach_der_antwort_gemeldet(): void
    {
        $this->assertSame(
            ['antwort-fertig:500', 'versand:[DRINGEND] [Testprojekt] RuntimeException'],
            $this->eigenerProzess('middleware'),
        );
    }

    // ── AK2 ──────────────────────────────────────────────────────────────────

    // AK2
    public function test_ak2_befehl_verschickt_sofort(): void
    {
        $beimRuecksprung = null;
        Artisan::command('test:melden', function () use (&$beimRuecksprung): void {
            // $this ist hier der Befehl; gemessen wird über die Closure des Tests.
            $beimRuecksprung = ($this->laravel->make('test.messung'))();
        });
        $this->app->instance('test.messung', function (): int {
            $this->melde('aus.dem.befehl');

            return count($this->mails('schaltbar'));
        });

        Artisan::call('test:melden');

        $this->assertSame(1, $beimRuecksprung);
    }

    // AK2
    public function test_ak2_queue_worker_verschickt_sofort(): void
    {
        config(['queue.default' => 'database', 'queue.failed.driver' => 'null']);
        Schema::create('jobs', static function (Blueprint $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $beimRuecksprung = null;
        MeldenderJob::$nachRuecksprung = function () use (&$beimRuecksprung): void {
            $beimRuecksprung = count($this->mails('schaltbar'));
        };

        $this->app->make('queue')->push(new MeldenderJob);
        $this->assertNull($beimRuecksprung, 'Der Job soll erst im Worker laufen.');
        Artisan::call('queue:work', ['--once' => true]);

        $this->assertSame(1, $beimRuecksprung);
    }

    // ── AK3 ──────────────────────────────────────────────────────────────────

    // AK3
    public function test_ak3_exit_in_der_anfrage_verschickt_beim_prozessende(): void
    {
        $this->assertSame(
            ['anfrage-ende', 'versand:[Testprojekt] Vor dem Abbruch'],
            $this->eigenerProzess('exit'),
        );
    }

    // AK3: der fatale Fehler selbst darf zusätzlich gemeldet werden
    public function test_ak3_fataler_fehler_verschickt_beim_prozessende(): void
    {
        $zeilen = $this->eigenerProzess('fatal');

        $this->assertSame('anfrage-ende', $zeilen[0] ?? null);
        $this->assertCount(1, array_keys($zeilen, 'versand:[Testprojekt] Vor dem Abbruch', true));
        $this->assertStringNotContainsString('antwort-fertig', implode("\n", $zeilen), 'Der Fehler war nicht fatal.');
    }

    // ── AK4 ──────────────────────────────────────────────────────────────────

    // AK4
    public function test_ak4_meldung_nennt_den_zeitpunkt_des_vorfalls(): void
    {
        $abschliessen = $this->antworte('/melden');
        $this->travelTo(CarbonImmutable::parse('2026-10-20 12:00:09'));
        $abschliessen();

        $text = $this->mailText($this->mail(0, 'schaltbar'));
        $this->assertStringContainsString('Zeitpunkt: 20.10.2026 12:00:00', $text);
        $this->assertStringContainsString('http://localhost/melden', $text);
    }

    // ── AK9 ──────────────────────────────────────────────────────────────────

    // AK9
    public function test_ak9_stoerung_waehrend_des_versands_nach_der_antwort_loest_keine_meldung_aus(): void
    {
        $this->kanal->beimVersand = static function (): void {
            Log::critical('Kritisch während des Versands');
            report(new RuntimeException('Fehler während des Versands'));
        };

        $abschliessen = $this->antworte('/melden');
        $this->assertCount(0, $this->kanal->versuche);
        $abschliessen();

        $this->assertSame(['port.web'], $this->zugestellt());
        $this->assertStringContainsString('Kritisch während des Versands', $this->logText());

        // Gegenprobe: außerhalb des Versands löst derselbe Log-Eintrag eine Meldung aus.
        $this->kanalReparieren();
        Log::critical('Kritisch während des Versands');
        $this->assertCount(2, $this->zugestellt());
    }

    /** @return list<string> Protokoll des Prozesses, siehe tests/Fakes/web-anfrage.php */
    private function eigenerProzess(string $modus): array
    {
        $datei = (string) tempnam(sys_get_temp_dir(), 'alerts-prozess-');

        try {
            $prozess = new Process(
                [(string) (new PhpExecutableFinder)->find(), __DIR__.'/../Fakes/web-anfrage.php', $modus, $datei],
                env: ['APP_RUNNING_IN_CONSOLE' => 'false'],
                timeout: 30,
            );
            $prozess->run();
            $zeilen = file($datei, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $this->assertNotSame([], $zeilen, 'Prozess ohne Protokoll: '.$prozess->getErrorOutput().$prozess->getOutput());

            return $zeilen;
        } finally {
            unlink($datei);
        }
    }
}
