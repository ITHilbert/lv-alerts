<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Exceptions;

/** Der Cache-Store der 404-Tagessammlung ist nicht nutzbar. Bewusst nur mit dem Klassennamen der Ursache. */
final class TagessammlungNichtVerfuegbar extends \RuntimeException
{
    public static function wegen(\Throwable $ursache): self
    {
        return new self('404-Tagessammlung nicht verfügbar ('.$ursache::class.').', previous: $ursache);
    }
}
