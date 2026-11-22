<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Contracts;

use ITHilbert\Alerts\Domain\PostfachNachricht;

/**
 * Öffentlicher Port: offene Meldungen des Kanals `datenbank` abholen.
 * Abgeholte Meldungen gelten als zugestellt und werden nicht erneut geliefert.
 */
interface Postfach
{
    /** @return list<PostfachNachricht> Offene Meldungen, älteste zuerst, höchstens `$limit`. */
    public function abholen(int $limit = 50): array;
}
