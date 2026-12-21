<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Domain;

/** Inhalt der Tagessammlung: gemerkte Pfade und Aufrufe, deren Pfad wegen der Speichergrenze nicht gemerkt wurde. */
final readonly class Tagesstand404
{
    /** @param list<SammelPfad404> $pfade */
    public function __construct(
        public array $pfade,
        public int $nichtGemerkteAufrufe = 0,
    ) {}

    public function istLeer(): bool
    {
        return $this->pfade === [] && $this->nichtGemerkteAufrufe === 0;
    }
}
