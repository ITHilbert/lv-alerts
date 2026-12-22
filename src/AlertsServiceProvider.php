<?php

declare(strict_types=1);

namespace ITHilbert\Alerts;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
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
use ITHilbert\Alerts\Application\Aufschub;
use ITHilbert\Alerts\Application\Drosselung;
use ITHilbert\Alerts\Application\FreigabeLinks;
use ITHilbert\Alerts\Application\MeldeAlert;
use ITHilbert\Alerts\Application\Nachversandablage;
use ITHilbert\Alerts\Application\Protokoll;
use ITHilbert\Alerts\Application\StandardAlertReporter;
use ITHilbert\Alerts\Application\Tagessammlung404;
use ITHilbert\Alerts\Application\Versandschutz;
use ITHilbert\Alerts\Application\VersendeNachversand;
use ITHilbert\Alerts\Console\NachversandCommand;
use ITHilbert\Alerts\Console\ResetCommand;
use ITHilbert\Alerts\Console\Sammelmail404Command;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Contracts\Postfach;
use ITHilbert\Alerts\Erfassung\ExceptionErfasser;
use ITHilbert\Alerts\Erfassung\LogErfasser;
use ITHilbert\Alerts\Erfassung\StatusErfasser;
use ITHilbert\Alerts\Infrastructure\AnfrageHalter;
use ITHilbert\Alerts\Infrastructure\CacheDrosselung;
use ITHilbert\Alerts\Infrastructure\CacheNachversandablage;
use ITHilbert\Alerts\Infrastructure\CacheTagessammlung404;
use ITHilbert\Alerts\Infrastructure\Datenbank\DatenbankPostfach;
use ITHilbert\Alerts\Infrastructure\LaravelAktuelleAnfrage;
use ITHilbert\Alerts\Infrastructure\NachAntwort;
use ITHilbert\Alerts\Infrastructure\NotificationVersand;
use ITHilbert\Alerts\Infrastructure\SignierteFreigabeLinks;
use ITHilbert\Alerts\Infrastructure\StoerfestesLog;

final class AlertsServiceProvider extends ServiceProvider
{
    /** Abrufe des Postfachs je Minute und IP. */
    private const POSTFACH_PRO_MINUTE = 30;

    private const SAMMELMAIL_UHRZEIT = '07:00';

    /** Nach einem abgebrochenen Lauf bliebe der Nachversand sonst 24 Stunden gesperrt. */
    private const NACHVERSAND_SPERRE_MINUTEN = 60;

    public function register(): void
    {
        $this->fuehreConfigZusammen();

        $this->app->singleton(Protokoll::class, StoerfestesLog::class);
        $this->app->singleton(Drosselung::class, CacheDrosselung::class);
        $this->app->singleton(Tagessammlung404::class, CacheTagessammlung404::class);
        $this->app->singleton(Nachversandablage::class, CacheNachversandablage::class);
        // Fertige Instanzen: Unter Octane teilen sich so alle Anfrage-Apps dieselbe Liste und denselben Schutz.
        $this->app->instance(Aufschub::class, new NachAntwort(new StoerfestesLog));
        $this->app->instance(Versandschutz::class, new Versandschutz);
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
     * Ausnahme: `erfassung.http_404_dringend` ergänzt den Standard, damit das Impressum immer dringend bleibt.
     */
    private function fuehreConfigZusammen(): void
    {
        // Auch bei gecachter Config: Die Zusammenführung ist idempotent und ändert gecachte Werte nicht.
        $config = $this->app['config'];
        $paket = require __DIR__.'/Config/alerts.php';

        $alerts = $this->mische($paket, (array) $config->get('alerts', []));

        if (is_array($alerts['erfassung'] ?? null)) {
            $alerts['erfassung']['http_404_dringend'] = $this->ergaenze(
                $paket['erfassung']['http_404_dringend'],
                (array) ($alerts['erfassung']['http_404_dringend'] ?? []),
            );
        }

        $config->set('alerts', $alerts);
    }

    /**
     * @param  list<string>  $standard
     * @param  array<array-key, mixed>  $projekt
     * @return list<string>
     */
    private function ergaenze(array $standard, array $projekt): array
    {
        $eintraege = array_map(
            static fn (string $eintrag): string => ltrim(trim($eintrag), '/'),
            array_filter($projekt, 'is_string'),
        );

        return array_values(array_unique([...$standard, ...array_filter($eintraege, static fn (string $eintrag): bool => $eintrag !== '')]));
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
            $this->commands([ResetCommand::class, Sammelmail404Command::class, NachversandCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(Sammelmail404Command::NAME)
                ->dailyAt($this->sammelmailUhrzeit())
                ->withoutOverlapping();

            $schedule->command(NachversandCommand::NAME)
                ->everyFiveMinutes()
                ->when(fn (): bool => $this->app->make(VersendeNachversand::class)->stehtAn())
                ->withoutOverlapping(self::NACHVERSAND_SPERRE_MINUTEN);
        });

        $this->registriereRouten();
        $this->registriereEingaenge();
    }

    /** Uhrzeit HH:MM aus der Config; Ungültiges fällt mit Warnung auf den Standard zurück. */
    private function sammelmailUhrzeit(): string
    {
        $uhrzeit = trim((string) config('alerts.erfassung.http_404_sammelmail.uhrzeit', self::SAMMELMAIL_UHRZEIT));

        if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $uhrzeit) === 1) {
            return $uhrzeit;
        }

        $this->app['log']->warning('Alerts: Ungültige Uhrzeit für die 404-Sammelmail, verwendet '.self::SAMMELMAIL_UHRZEIT.'.');

        return self::SAMMELMAIL_UHRZEIT;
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
