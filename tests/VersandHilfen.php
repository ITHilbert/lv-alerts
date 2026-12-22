<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;
use ITHilbert\Alerts\Tests\Fakes\SchaltbarerTransport;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use UnexpectedValueException;

/**
 * Hilfen für Versand nach der Antwort und Nachversand (versand-nach-antwort, #4620).
 * Nur in Klassen, die von {@see TestCase} erben; {@see kanalEinrichten()} im setUp() rufen.
 */
trait VersandHilfen
{
    protected SchaltbarerTransport $kanal;

    /** Mail als einziger Kanal, über einen Transport, den der Test stören kann. */
    protected function kanalEinrichten(): void
    {
        $this->kanal = new SchaltbarerTransport;
        $this->app['mail.manager']->extend('schaltbar', fn (): SchaltbarerTransport => $this->kanal);
        config([
            'mail.mailers.schaltbar' => ['transport' => 'schaltbar'],
            'alerts.channels' => 'mail',
            'alerts.mail.mailer' => 'schaltbar',
        ]);
    }

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        $router->middleware('web')->group(function ($router): void {
            $router->get('/melden', function (): string {
                $this->melde((string) request('key', 'port.web'));

                return 'ok';
            });
            $router->get('/kritisch', static function (): string {
                Log::critical('Kritisch aus der Route');

                return 'ok';
            });
        });
    }

    protected function melde(string $schluessel): void
    {
        $this->app->make(AlertReporter::class)->melde(new Meldung(
            schluessel: $schluessel,
            titel: 'Titel '.$schluessel,
            fehlertext: 'Fehlertext äöü <'.$schluessel.'>',
            details: ['Auftrag' => 'A-4711', 'Versuch' => 3, 'Letzter' => true, 'Leer' => null],
        ));
    }

    /** @param (Closure(Email): bool)|null $nur ohne Angabe scheitert jede Mail */
    protected function kanalStoeren(?Closure $nur = null): void
    {
        $this->kanal->beimVersand = static function (Email $mail) use ($nur): void {
            if ($nur === null || $nur($mail)) {
                throw new TransportException('SMTP nicht erreichbar');
            }
        };
    }

    protected function kanalReparieren(): void
    {
        $this->kanal->beimVersand = null;
    }

    /** Jeder Log-Eintrag wirft, wie bei voller Platte. */
    protected function logStoeren(): void
    {
        config([
            'logging.channels.gestoert' => [
                'driver' => 'custom',
                'via' => static fn (): Logger => new Logger('gestoert', [new class extends AbstractProcessingHandler
                {
                    protected function write(LogRecord $record): void
                    {
                        throw new UnexpectedValueException('Log nicht schreibbar');
                    }
                }]),
            ],
            'logging.default' => 'gestoert',
        ]);

        try {
            Log::info('Gegenprobe');
            $this->fail('Das Log sollte gestört sein.');
        } catch (UnexpectedValueException) {
        }
    }

    protected function logReparieren(): void
    {
        config(['logging.default' => 'null']);
    }

    /** Legt je Schlüssel eine gescheiterte Meldung an; der Kanal geht danach wieder. */
    protected function scheitern(string ...$schluessel): void
    {
        $this->kanalStoeren();
        foreach ($schluessel as $einer) {
            $this->melde($einer);
        }
        $this->kanalReparieren();
    }

    /** @return list<string> Schlüssel der zugestellten Port-Meldungen (sonst der Betreff), in Reihenfolge */
    protected function zugestellt(): array
    {
        return array_map(
            fn ($mail): string => (string) preg_replace('/^.*\] Titel /', '', $this->betreff($mail)),
            $this->mails('schaltbar'),
        );
    }

    protected function nachversand(): int
    {
        return Artisan::call('alerts:nachversand');
    }

    /** Bearbeitet die Anfrage bis zur fertigen Antwort, ohne sie abzuschließen (anders als `$this->get()`). */
    protected function antworte(string $pfad): Closure
    {
        $kernel = $this->app->make(Kernel::class);
        $request = Request::create('http://localhost'.$pfad);
        $antwort = $kernel->handle($request);

        return static function () use ($kernel, $request, $antwort): Response {
            $kernel->terminate($request, $antwort);

            return $antwort;
        };
    }

    /** @return list<string> Warnungen, die weder Kanal noch Drosselung schreiben */
    protected function eigeneWarnungen(): array
    {
        $texte = array_map(static fn (MessageLogged $e): string => $e->message.' '.json_encode($e->context), $this->logsMitLevel('warning'));

        return array_values(array_filter(
            $texte,
            static fn (string $t): bool => ! str_contains($t, 'Versand über Kanal') && ! str_contains($t, 'Drosselung') && ! str_contains($t, 'Ersatz-Sperre'),
        ));
    }
}
