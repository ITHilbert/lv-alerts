<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Domain;

/** Ein 404 für die Tagessammlung: Pfad, Referer ohne Query-String und Quelle „IP · User-Agent“ im Klartext. */
final readonly class Aufruf404
{
    public function __construct(
        public string $pfad,
        public ?string $referer,
        public bool $eigenerToterLink,
        public string $quelle,
    ) {}
}
