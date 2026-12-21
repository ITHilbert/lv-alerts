<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use Carbon\CarbonImmutable;
use ITHilbert\Alerts\Domain\Aufruf404;
use ITHilbert\Alerts\Domain\Tagesstand404;
use ITHilbert\Alerts\Exceptions\TagessammlungNichtVerfuegbar;

/** Sammelt die 404 eines Kalendertags für die tägliche Sammelmail. */
interface Tagessammlung404
{
    /** @throws TagessammlungNichtVerfuegbar */
    public function merke(CarbonImmutable $tag, Aufruf404 $aufruf): void;

    /** @throws TagessammlungNichtVerfuegbar */
    public function lies(CarbonImmutable $tag): Tagesstand404;

    /**
     * Liest und leert die Sammlung des Tages in einem Schritt (unter derselben Sperre wie merke()).
     *
     * @throws TagessammlungNichtVerfuegbar
     */
    public function entnimm(CarbonImmutable $tag): Tagesstand404;
}
