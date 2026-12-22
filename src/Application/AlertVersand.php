<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Exceptions\VersandGescheitert;

interface AlertVersand
{
    /**
     * Verschickt über alle konfigurierten Kanäle; ein Kanalfehler stoppt die übrigen nicht.
     * Ohne eingerichteten Kanal passiert nichts.
     *
     * @throws VersandGescheitert wenn alle versuchten Kanäle gescheitert sind
     */
    public function sende(Alert $alert): void;
}
