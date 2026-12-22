<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Fakes;

use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;

/** Meldet im Queue-Worker und ruft direkt nach dem Rücksprung aus melde() die Messung auf. */
final class MeldenderJob implements ShouldQueue
{
    /** @var (Closure(): void)|null */
    public static ?Closure $nachRuecksprung = null;

    public function handle(AlertReporter $reporter): void
    {
        $reporter->melde(new Meldung(schluessel: 'aus.dem.job', titel: 'Aus dem Job'));

        if (self::$nachRuecksprung !== null) {
            (self::$nachRuecksprung)();
        }
    }
}
