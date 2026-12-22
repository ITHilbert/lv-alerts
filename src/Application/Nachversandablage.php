<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Exceptions\NachversandablageNichtVerfuegbar;

/** Meldungen, deren Versand auf allen Kanälen gescheitert ist, bis zum Nachversand. */
interface Nachversandablage
{
    /** Frist ab dem Vorfall; danach verfällt die Meldung. */
    public const AUFBEWAHRUNG_TAGE = 3;

    public const MAX_MELDUNGEN = 50;

    /**
     * Legt eine Meldung ab oder nach gescheitertem Nachversand zurück; die Frist zählt immer ab dem Vorfall.
     *
     * @return bool false, wenn alle Plätze belegt sind
     *
     * @throws NachversandablageNichtVerfuegbar
     */
    public function ablegen(Alert $alert): bool;

    /**
     * Entnimmt die älteste Meldung; Verfallenes und Unlesbares wird dabei verworfen.
     *
     * @throws NachversandablageNichtVerfuegbar
     */
    public function entnimm(): ?Alert;

    /** @throws NachversandablageNichtVerfuegbar */
    public function istLeer(): bool;
}
