<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Domain;

use Carbon\CarbonImmutable;

/** Eine abgeholte Meldung aus dem Postfach (Kanal `datenbank`). */
final readonly class PostfachNachricht
{
    public function __construct(
        public int $id,
        public string $projekt,
        public string $umgebung,
        public string $quelle,
        public string $titel,
        public string $text,
        public string $fingerabdruck,
        public CarbonImmutable $erstellt,
    ) {}

    /** @return array{id: int, projekt: string, umgebung: string, quelle: string, titel: string, text: string, fingerabdruck: string, erstellt: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'projekt' => $this->projekt,
            'umgebung' => $this->umgebung,
            'quelle' => $this->quelle,
            'titel' => $this->titel,
            'text' => $this->text,
            'fingerabdruck' => $this->fingerabdruck,
            'erstellt' => $this->erstellt->toIso8601String(),
        ];
    }
}
