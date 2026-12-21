<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Filesystem\Filesystem;
use ITHilbert\Alerts\Application\AlertVersand;
use ITHilbert\Alerts\Application\Tagessammlung404;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Domain\Aufruf404;
use ITHilbert\Alerts\Infrastructure\NotificationVersand;
use ITHilbert\Alerts\Tests\LadeKonfig;
use ITHilbert\Alerts\Tests\SammelmailHilfen;
use ITHilbert\Alerts\Tests\TestCase;

/** 404-sammelmail AK16 (#4451): Zählen und Entnehmen der Tagessammlung unter Nebenläufigkeit. */
final class SammelmailNebenlaeufigkeitTest extends TestCase
{
    use LadeKonfig;
    use SammelmailHilfen;

    private ?string $cachePfad = null;

    protected function tearDown(): void
    {
        if ($this->cachePfad !== null) {
            (new Filesystem)->deleteDirectory($this->cachePfad);
        }

        parent::tearDown();
    }

    private function tag(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->sammelDatum)->startOfDay();
    }

    // AK16: ein 404, der während des Versands eintrifft, bleibt für einen späteren Versand erhalten
    public function test_404_waehrend_des_versands_geht_nicht_verloren(): void
    {
        $this->toterLink('/vorher');

        $echt = $this->app->make(NotificationVersand::class);
        $sammlung = $this->app->make(Tagessammlung404::class);
        $tag = $this->tag();
        $this->app->instance(AlertVersand::class, new class($echt, $sammlung, $tag) implements AlertVersand
        {
            private bool $einmal = false;

            public function __construct(
                private readonly AlertVersand $echt,
                private readonly Tagessammlung404 $sammlung,
                private readonly CarbonImmutable $tag,
            ) {}

            public function sende(Alert $alert): void
            {
                if (! $this->einmal) {
                    $this->einmal = true;
                    $this->sammlung->merke($this->tag, new Aufruf404('/waehrend-versand', null, false, '198.51.100.7 · Testbrowser'));
                }

                $this->echt->sende($alert);
            }
        });

        $this->sammelmailVersenden();
        $this->assertCount(1, $this->sammelmails());
        $this->assertStringContainsString('/vorher', $this->mailText($this->sammelmails()[0]));

        $this->sammelmailVersenden();

        $this->assertCount(2, $this->sammelmails(), 'Der 404 aus dem Versand muss in einer weiteren Sammelmail stehen.');
        $zweite = $this->mailText($this->sammelmails()[1]);
        $this->assertStringContainsString('/waehrend-versand', $zweite);
        $this->assertStringNotContainsString('/vorher', $zweite);
    }

    // AK16: parallele Prozesse verlieren keine Zählung (Cache-Lock, File-Store)
    public function test_parallele_prozesse_verlieren_keine_zaehlung(): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('pcntl/posix fehlen');
        }

        $this->cachePfad = sys_get_temp_dir().'/alerts-parallel-'.bin2hex(random_bytes(6));
        config([
            'cache.stores.parallel' => ['driver' => 'file', 'path' => $this->cachePfad, 'lock_path' => $this->cachePfad],
            'alerts.drosselung.store' => 'parallel',
        ]);

        $prozesse = 6;
        $jeProzess = 20;
        $tag = $this->tag();
        $kinder = [];

        for ($i = 0; $i < $prozesse; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork fehlgeschlagen');

            if ($pid === 0) {
                $sammlung = $this->app->make(Tagessammlung404::class);
                for ($j = 0; $j < $jeProzess; $j++) {
                    $sammlung->merke($tag, new Aufruf404('/parallel-'.($j % 5), null, false, '192.0.2.'.$i.' · Testbrowser'));
                }
                // Ohne PHPUnit-Shutdown beenden.
                posix_kill(posix_getpid(), SIGKILL);
            }

            $kinder[] = $pid;
        }

        foreach ($kinder as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $stand = $this->app->make(Tagessammlung404::class)->lies($tag);
        $summe = array_sum(array_map(static fn ($pfad): int => $pfad->aufrufe, $stand->pfade)) + $stand->nichtGemerkteAufrufe;

        $this->assertSame($prozesse * $jeProzess, $summe);
    }
}
