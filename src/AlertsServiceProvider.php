<?php

declare(strict_types=1);

namespace ITHilbert\Alerts;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Events\Routing;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ITHilbert\Alerts\Application\AktuelleAnfrage;
use ITHilbert\Alerts\Application\AlertVersand;
use ITHilbert\Alerts\Application\Drosselung;
use ITHilbert\Alerts\Application\FreigabeLinks;
use ITHilbert\Alerts\Application\MeldeAlert;
use ITHilbert\Alerts\Application\StandardAlertReporter;
use ITHilbert\Alerts\Console\ResetCommand;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Contracts\Postfach;
use ITHilbert\Alerts\Erfassung\ExceptionErfasser;
use ITHilbert\Alerts\Erfassung\LogErfasser;
use ITHilbert\Alerts\Erfassung\StatusErfasser;
use ITHilbert\Alerts\Infrastructure\AnfrageHalter;
use ITHilbert\Alerts\Infrastructure\CacheDrosselung;
use ITHilbert\Alerts\Infrastructure\Datenbank\DatenbankPostfach;
use ITHilbert\Alerts\Infrastructure\LaravelAktuelleAnfrage;
use ITHilbert\Alerts\Infrastructure\NotificationVersand;
use ITHilbert\Alerts\Infrastructure\SignierteFreigabeLinks;

final class AlertsServiceProvider extends ServiceProvider
{
    /** Abrufe des Postfachs je Minute und IP. */
    private const POSTFACH_PRO_MINUTE = 30;

    public function register(): void
    {
        $this->fuehreConfigZusammen();

        $this->app->singleton(Drosselung::class, CacheDrosselung::class);
        $this->app->singleton(AlertVersand::class, NotificationVersand::class);
        $this->app->singleton(FreigabeLinks::class, SignierteFreigabeLinks::class);
        $this->app->scoped(AnfrageHalter::class);
        $this->app->singleton(AktuelleAnfrage::class, LaravelAktuelleAnfrage::class);
        $this->app->singleton(MeldeAlert::class);
        $this->app->singleton(AlertReporter::class, StandardAlertReporter::class);
        $this->app->singleton(DatenbankPostfach::class);
        $this->app->singleton(Postfach::class, DatenbankPostfach::class);
    }

    /**
     * Paket-Standard unter die Projekt-Config legen: assoziative Arrays rekursiv, Listen ersetzt das Projekt vollständig.
     */
    private function fuehreConfigZusammen(): void
    {
        // Auch bei gecachter Config: Die Zusammenführung ist idempotent und ändert gecachte Werte nicht.
        $config = $this->app['config'];
        $paket = require __DIR__.'/Config/alerts.php';

        $config->set('alerts', $this->mische($paket, (array) $config->get('alerts', [])));
    }

    /**
     * @param  array<array-key, mixed>  $standard
     * @param  array<array-key, mixed>  $projekt
     * @return array<array-key, mixed>
     */
    private function mische(array $standard, array $projekt): array
    {
        foreach ($projekt as $schluessel => $wert) {
            if (
                is_array($wert)
                && ! array_is_list($wert)
                && isset($standard[$schluessel])
                && is_array($standard[$schluessel])
                && ! array_is_list($standard[$schluessel])
            ) {
                $standard[$schluessel] = $this->mische($standard[$schluessel], $wert);
            } else {
                $standard[$schluessel] = $wert;
            }
        }

        return $standard;
    }

    public function boot(): void
    {
        // Erneut zusammenführen: Setzt etwas die Projekt-Config erst nach register() (z. B. Testbench), gilt sie trotzdem.
        $this->fuehreConfigZusammen();

        $this->loadViewsFrom(__DIR__.'/Resources/views', 'alerts');

        $this->publishes([
            __DIR__.'/Config/alerts.php' => config_path('alerts.php'),
        ], 'alerts-config');

        $this->publishes([
            __DIR__.'/Resources/views' => resource_path('views/vendor/alerts'),
        ], 'alerts-views');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'alerts-migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([ResetCommand::class]);
        }

        $this->registriereRouten();
        $this->registriereEingaenge();
    }

    private function registriereRouten(): void
    {
        // Der Limiter gilt auch bei gecachten Routen, deshalb vor der Prüfung.
        RateLimiter::for('alerts-postfach', static fn (Request $request): Limit => Limit::perMinute(self::POSTFACH_PRO_MINUTE)
            ->by('alerts-postfach|'.$request->ip()));

        if ($this->app->routesAreCached()) {
            return;
        }

        $middleware = array_values(array_filter((array) config('alerts.freigabe.middleware', [])));

        Route::middleware([...$middleware, 'signed'])
            ->prefix((string) config('alerts.freigabe.prefix', 'alerts'))
            ->group(__DIR__.'/Routes/freigabe.php');

        Route::middleware(['throttle:alerts-postfach'])
            ->prefix((string) config('alerts.freigabe.prefix', 'alerts'))
            ->group(__DIR__.'/Routes/postfach.php');
    }

    private function registriereEingaenge(): void
    {
        // Der Callback darf nie false liefern, sonst unterdrückt Laravel sein normales Logging.
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->reportable(function (\Throwable $e): void {
                    $this->app->make(ExceptionErfasser::class)->erfasse($e);
                });
            }
        });

        $events = $this->app['events'];

        $events->listen(MessageLogged::class, fn (MessageLogged $e) => $this->app->make(LogErfasser::class)->behandle($e));
        $events->listen(Routing::class, fn (Routing $e) => $this->app->make(AnfrageHalter::class)->setze($e->request));
        $events->listen(RequestHandled::class, function (RequestHandled $e): void {
            $this->app->make(StatusErfasser::class)->behandle($e);
            $this->app->make(AnfrageHalter::class)->vergiss();
        });
    }
}
