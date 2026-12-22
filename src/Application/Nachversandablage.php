<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use ITHilbert\Alerts\Domain\AbgelegteMeldung;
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
    public function ablegen(AbgelegteMeldung $meldung): bool;

    /**
     * Entnimmt die älteste fällige Meldung; Verfallenes und Unlesbares wird dabei verworfen.
     *
     * @throws NachversandablageNichtVerfuegbar
     */
    public function entnimm(): ?AbgelegteMeldung;

    /** @throws NachversandablageNichtVerfuegbar */
    public function hatFaelliges(): bool;
}
