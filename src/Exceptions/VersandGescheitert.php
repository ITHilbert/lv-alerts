<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Exceptions;

/** Kein versuchter Kanal hat die Meldung angenommen. Die Ursachen je Kanal stehen (bereinigt) im Log. */
final class VersandGescheitert extends \RuntimeException
{
    /** @param list<string> $kanaele */
    public static function ueber(array $kanaele): self
    {
        return new self('Versand über alle Kanäle gescheitert ('.implode(', ', $kanaele).'), Ursache im Log.');
    }
}
