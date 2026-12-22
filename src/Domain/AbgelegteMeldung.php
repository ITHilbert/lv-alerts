<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Domain;

use Carbon\CarbonImmutable;

/** Gescheiterte Meldung samt Stand des Nachversands. Ohne Fälligkeit ist sie sofort fällig. */
final readonly class AbgelegteMeldung
{
    private const ERSTE_WARTEZEIT_MINUTEN = 10;

    private const MAX_WARTEZEIT_MINUTEN = 360;

    public function __construct(
        public Alert $alert,
        public int $fehlschlaege = 0,
        public ?CarbonImmutable $faelligAb = null,
    ) {}

    /** Nach jedem gescheiterten Nachversand verdoppelt sich die Wartezeit bis zur Obergrenze. */
    public function nachFehlschlag(CarbonImmutable $jetzt): self
    {
        $minuten = min(self::MAX_WARTEZEIT_MINUTEN, self::ERSTE_WARTEZEIT_MINUTEN * 2 ** $this->fehlschlaege);

        return new self($this->alert, $this->fehlschlaege + 1, $jetzt->addMinutes((int) $minuten));
    }
}
