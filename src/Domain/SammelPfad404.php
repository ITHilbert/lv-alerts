<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Domain;

/** Ein Pfad der Tagessammlung mit Anzahl, bis zu 3 Referern (null = kein Referer) und bis zu 3 Quellen. */
final readonly class SammelPfad404
{
    /**
     * @param  list<string|null>  $referer
     * @param  list<string>  $quellen
     */
    public function __construct(
        public string $pfad,
        public int $aufrufe,
        public bool $eigenerToterLink,
        public array $referer,
        public array $quellen,
    ) {}
}
