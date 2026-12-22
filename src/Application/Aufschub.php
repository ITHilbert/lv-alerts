<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

/** Verschiebt Arbeit, auf die der Besucher nicht warten soll. */
interface Aufschub
{
    /**
     * In einer Web-Anfrage läuft die Arbeit erst, wenn die Antwort übergeben ist, sonst sofort.
     *
     * @param  \Closure(): void  $arbeit
     */
    public function nachAntwort(\Closure $arbeit): void;
}
