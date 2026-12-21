<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Domain;

use Carbon\CarbonImmutable;

/** Inhalt der täglichen 404-Sammelmail: eigene tote Links zuerst, je Abschnitt nach Anzahl, dann alphabetisch. */
final readonly class Sammelbericht404
{
    /**
     * @param  list<SammelPfad404>  $eigene
     * @param  list<SammelPfad404>  $weitere
     */
    private function __construct(
        public CarbonImmutable $tag,
        public array $eigene,
        public array $weitere,
        public int $pfade,
        public int $aufrufe,
        public int $restPfade,
        public int $restAufrufe,
    ) {}

    public static function aus(Tagesstand404 $stand, CarbonImmutable $tag, int $grenze): self
    {
        $sortiert = $stand->pfade;
        usort($sortiert, static fn (SammelPfad404 $a, SammelPfad404 $b): int => [$b->eigenerToterLink, $b->aufrufe, $a->pfad] <=> [$a->eigenerToterLink, $a->aufrufe, $b->pfad]);

        $gezeigt = array_slice($sortiert, 0, max(0, $grenze));
        $rest = array_slice($sortiert, count($gezeigt));
        $aufrufe = static fn (array $pfade): int => array_sum(array_map(static fn (SammelPfad404 $p): int => $p->aufrufe, $pfade));

        return new self(
            tag: $tag,
            eigene: array_values(array_filter($gezeigt, static fn (SammelPfad404 $p): bool => $p->eigenerToterLink)),
            weitere: array_values(array_filter($gezeigt, static fn (SammelPfad404 $p): bool => ! $p->eigenerToterLink)),
            pfade: count($sortiert),
            aufrufe: $aufrufe($sortiert) + $stand->nichtGemerkteAufrufe,
            restPfade: count($rest),
            restAufrufe: $aufrufe($rest) + $stand->nichtGemerkteAufrufe,
        );
    }

    /** Kopfzeile für Betreff, Telegram, ntfy und Postfach – ohne Pfade. */
    public function titel(): string
    {
        return '404-Sammelmeldung '.$this->tag->format('d.m.Y').': '.$this->pfade.' Pfade, '.$this->aufrufe.' Aufrufe';
    }
}
