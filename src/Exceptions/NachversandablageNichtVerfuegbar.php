<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Exceptions;

/** Der Cache-Store der Nachversandablage ist nicht nutzbar. Bewusst nur mit dem Klassennamen der Ursache. */
final class NachversandablageNichtVerfuegbar extends \RuntimeException
{
    public static function wegen(\Throwable $ursache): self
    {
        return new self('Nachversandablage nicht verfügbar ('.$ursache::class.').', previous: $ursache);
    }
}
