<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Routing\Events\Routing;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Log;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;
use ITHilbert\Alerts\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/** Grundgerüst AK20: Telegram bekommt das Routen-Muster, nie Parameterwerte (#4555). */
final class TelegramAdresseTest extends TestCase
{
    private const PFAD = '/kontaktformular/file/hash4711/Lebenslauf-Erika-Muster.pdf/99';

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        $router->middleware('web')->group(function (Router $router): void {
            $router->get('/kontaktformular/file/{hash}/{name}/{id?}', static fn () => throw new RuntimeException('Boom'));
            $router->get('/log/{name}', static function (): string {
                Log::critical('Störung im Dienst');

                return 'ok';
            });
            $router->get('/port/{name}', static function (): string {
                app(AlertReporter::class)->melde(new Meldung('test.port', 'Störung', str_repeat('x', 3000)));

                return 'ok';
            });
        });
    }

    public function test_exception_auf_route_mit_parametern_nennt_in_telegram_nur_das_muster(): void
    {
        $this->get(self::PFAD.'?token=streng-geheim')->assertStatus(500);

        $this->assertEineMeldung();
        $this->assertStringContainsString('URL: http://localhost/kontaktformular/file/{hash}/{name}/{id?}', $this->telegramText());
        foreach (['hash4711', 'Lebenslauf', 'Erika', '/99', 'streng-geheim'] as $wert) {
            $this->assertStringNotContainsString($wert, $this->telegramNutzlast());
        }
    }

    public function test_mail_nennt_weiter_die_volle_adresse(): void
    {
        $this->get(self::PFAD)->assertStatus(500);

        $this->assertStringContainsString('http://localhost'.self::PFAD, $this->mailText($this->mail()));
    }

    public function test_exception_auf_route_ohne_parameter_nennt_den_pfad_wie_bisher(): void
    {
        $this->get('/kaputt')->assertStatus(500);

        $this->assertStringContainsString("12:00:00\nURL: http://localhost/kaputt\nOrt: ", $this->telegramText());
    }

    /** @return array<string, array{string}> */
    public static function weitereQuellen(): array
    {
        return ['Log' => ['log'], 'Port mit gekürztem Fehlertext' => ['port']];
    }

    #[DataProvider('weitereQuellen')]
    public function test_log_und_port_nennen_ebenfalls_nur_das_muster(string $pfad): void
    {
        $this->get("/{$pfad}/Erika-Muster")->assertOk();

        $this->assertStringContainsString("URL: http://localhost/{$pfad}/{name}", $this->telegramText());
        $this->assertStringNotContainsString('Erika', $this->telegramNutzlast());
        $this->assertStringContainsString("http://localhost/{$pfad}/Erika-Muster", $this->mailText($this->mail()));
    }

    public function test_ohne_gefundene_route_steht_keine_adresse_in_telegram(): void
    {
        // Die Anfrage ist schon bekannt, die Route noch nicht (Laravel sucht sie erst nach diesem Ereignis).
        $this->app['events']->listen(Routing::class, static fn () => Log::critical('Störung vor der Route'));

        $this->get('/unbekannt/Erika-Muster')->assertNotFound();

        $this->assertDoesNotMatchRegularExpression('/URL:/', $this->telegramText());
        $this->assertStringNotContainsString('Erika', $this->telegramNutzlast());
        $this->assertStringContainsString('/unbekannt/Erika-Muster', $this->mailText($this->mail()));
    }
}
