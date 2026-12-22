<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Auth\User;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use ITHilbert\Alerts\Tests\TestCase;

/** Grundgerüst AK20 für 403: kein Parameterwert in Telegram, ntfy und Postfach (#4564). */
final class VerbotenAdresseTest extends TestCase
{
    private const PFAD = '/akte/Erika-Muster/4711';

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        $router->middleware('web')->group(static function (Router $router): void {
            $router->get('/akte/{name}/{nummer}', static fn () => abort(403));
        });
    }

    private function rufeAuf(string $pfad): void
    {
        $this->actingAs((new User)->forceFill(['id' => 42]))->get($pfad)->assertForbidden();
    }

    private function assertOhneWerte(string $text): void
    {
        $this->assertMatchesRegularExpression('/403\.akte-name-nummer\.[0-9a-f]{12}/', $text);
        foreach (['erika', 'muster/', '4711'] as $wert) {
            $this->assertStringNotContainsStringIgnoringCase($wert, $text);
        }
    }

    public function test_telegram_nennt_nur_das_muster_die_mail_die_volle_adresse(): void
    {
        $this->rufeAuf(self::PFAD.'?token=streng-geheim');

        $this->assertEineMeldung();
        $this->assertStringContainsString('URL: http://localhost/akte/{name}/{nummer}', $this->telegramText());
        $this->assertOhneWerte($this->telegramText());
        $this->assertStringContainsString('http://localhost'.self::PFAD, $this->mailText($this->mail()));
    }

    public function test_ntfy_enthaelt_keinen_parameterwert(): void
    {
        $this->ntfyEinrichten();

        $this->rufeAuf(self::PFAD);

        $this->assertOhneWerte($this->ntfyBody());
        $this->assertStringNotContainsStringIgnoringCase('erika', (string) json_encode($this->ntfyAnfragen()[0]->headers()));
    }

    public function test_postfach_enthaelt_keinen_parameterwert(): void
    {
        $this->artisan('migrate')->run();
        config(['alerts.channels' => 'datenbank']);

        $this->rufeAuf(self::PFAD);

        $zeile = (array) DB::table('alerts_postfach')->sole();
        $this->assertOhneWerte((string) $zeile['text']);
        $this->assertOhneWerte((string) $zeile['fingerabdruck']);
    }

    public function test_route_ohne_parameter_meldet_den_pfad_wie_bisher(): void
    {
        $this->rufeAuf('/verboten');

        $this->assertStringContainsString('URL: http://localhost/verboten', $this->telegramText());
        $this->assertStringContainsString('403.verboten.'.substr(hash('sha256', '/verboten'), 0, 12), $this->telegramText());
    }

    public function test_zwei_pfade_derselben_route_ergeben_zwei_meldungen(): void
    {
        $this->rufeAuf(self::PFAD);
        $this->rufeAuf(self::PFAD);
        $this->rufeAuf('/akte/Max-Beispiel/4712');

        $this->assertCount(2, $this->telegramAnfragen());
    }

    public function test_403_vor_der_routensuche_nennt_in_telegram_keinen_pfad(): void
    {
        $this->app->make(Kernel::class)->pushMiddleware(SperrtVorDerRoute::class);

        $this->rufeAuf(self::PFAD);

        $this->assertDoesNotMatchRegularExpression('/URL:/', $this->telegramText());
        $this->assertStringNotContainsStringIgnoringCase('erika', $this->telegramNutzlast());
        $this->assertStringContainsString(self::PFAD, $this->mailText($this->mail()));
    }
}

/** Globale Middleware, die abweist, bevor Laravel die Route sucht. */
final class SperrtVorDerRoute
{
    public function handle(mixed $request, Closure $next): never
    {
        abort(403);
    }
}
