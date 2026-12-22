<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Container\Container;
use ITHilbert\Alerts\Application\Protokoll;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/** Schreibt ins Log der App; ist es gestört (z. B. Platte voll), ins Fehlerlog von PHP. */
final class StoerfestesLog implements Protokoll
{
    use LoggerTrait;

    /** @param array<array-key, mixed> $context */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        try {
            // Erst hier auflösen: Schon das Erzeugen des Logs kann scheitern, und unter Octane wechselt die App.
            Container::getInstance()->make(LoggerInterface::class)->log($level, $message, $context);
        } catch (\Throwable $e) {
            error_log($message.' [Log gestört: '.$e::class.']');
        }
    }
}
