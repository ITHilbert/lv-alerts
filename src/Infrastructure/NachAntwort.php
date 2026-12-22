<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use ITHilbert\Alerts\Application\Aufschub;
use Psr\Log\LoggerInterface;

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

    /** Der AnfrageHalter erkennt Web-Anfragen, die in der Konsole laufen (HTTP-Tests). */
    private function inWebAnfrage(Application $app): bool
    {
        return ! $app->runningInConsole() || $app->make(AnfrageHalter::class)->anfrage() !== null;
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
                $this->protokolliere($e);
            }
        }
    }

    private function protokolliere(\Throwable $e): void
    {
        $text = 'Alerts: Arbeit nach der Antwort gescheitert ('.$e::class.').';

        try {
            Container::getInstance()->make(LoggerInterface::class)->warning($text);
        } catch (\Throwable) {
            error_log($text); // Log selbst gestört; die übrige Arbeit läuft weiter
        }
    }
}
