<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use ITHilbert\Alerts\Application\Aufschub;
use ITHilbert\Alerts\Application\Protokoll;

/**
 * Merkt Arbeit in der Web-Anfrage vor und arbeitet sie beim Abschluss durch Laravel ab (die Antwort ist dann gesendet).
 * Netz für `exit`, fatale Fehler und danach Gemeldetes: das Ende des PHP-Prozesses.
 * Hält keine App-Instanz, weil unter Octane jede Anfrage eine eigene hat.
 */
final class NachAntwort implements Aufschub
{
    /** @var list<\Closure(): void> */
    private array $vorgemerkt = [];

    private bool $netzGespannt = false;

    private bool $prozessEndet = false;

    public function __construct(private readonly Protokoll $logger) {}

    /**
     * Letztes Netz: Bricht ein Versand am Prozessende mit `exit` ab, ruft PHP keine Shutdown-Funktion mehr, Destruktoren schon.
     * Vorher nichts tun, sonst verschickt eine weggeräumte App (Tests) ihre Reste.
     */
    public function __destruct()
    {
        if ($this->prozessEndet) {
            $this->arbeiteAb();
        }
    }

    public function nachAntwort(\Closure $arbeit): void
    {
        $app = Container::getInstance();

        if (! $app instanceof Application || ! $this->inWebAnfrage($app)) {
            $arbeit();

            return;
        }

        $this->vorgemerkt[] = $arbeit;

        // Jedes Mal: Ein früherer Callback kann schon gelaufen sein; bei leerer Liste tut er nichts.
        $app->terminating(fn () => $this->arbeiteAb());
        $this->spanneNetz();
    }

    /** In der Konsole zählt eine laufende Anfrage nur in Tests: Befehle und Worker bearbeiten Anfragen auch intern, dort wartet niemand. */
    private function inWebAnfrage(Application $app): bool
    {
        return ! $app->runningInConsole()
            || ($app->runningUnitTests() && $app->make(AnfrageHalter::class)->anfrage() !== null);
    }

    private function spanneNetz(): void
    {
        if ($this->netzGespannt) {
            return;
        }

        $this->netzGespannt = true;
        $schwach = \WeakReference::create($this); // sonst bliebe jede Test-App bis zum Prozessende im Speicher

        register_shutdown_function(static function () use ($schwach): void {
            $schwach->get()?->beimProzessende();
        });
    }

    private function beimProzessende(): void
    {
        $this->prozessEndet = true;
        $this->netzGespannt = false; // spätere Shutdown-Funktionen können noch melden

        if ($this->vorgemerkt === []) {
            return;
        }

        // Nach `exit` hat noch niemand die Antwort übergeben.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }

        $this->arbeiteAb();
    }

    private function arbeiteAb(): void
    {
        while (($arbeit = array_shift($this->vorgemerkt)) !== null) {
            try {
                $arbeit();
            } catch (\Throwable $e) {
                $this->logger->warning('Alerts: Arbeit nach der Antwort gescheitert ('.$e::class.').');
            }
        }
    }
}
