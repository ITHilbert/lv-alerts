<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

/** Merkt sich, dass gerade versendet wird: Störungen dabei dürfen keine neue Meldung auslösen (sonst Schleife). */
final class Versandschutz
{
    private bool $aktiv = false;

    public function aktiv(): bool
    {
        return $this->aktiv;
    }

    /**
     * Verschachtelt erlaubt; der äußere Aufruf bleibt geschützt.
     *
     * @template T
     *
     * @param  \Closure(): T  $arbeit
     * @return T
     */
    public function waehrend(\Closure $arbeit): mixed
    {
        $vorher = $this->aktiv;
        $this->aktiv = true;

        try {
            return $arbeit();
        } finally {
            $this->aktiv = $vorher;
        }
    }
}
