<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Exceptions;

/**
 * Das Postfach (Tabelle `alerts_postfach`) ist nicht nutzbar, z. B. weil die Migration fehlt.
 * Bewusst nur mit dem Klassennamen der Ursache: SQL-Fehler enthalten die Werte der Meldung.
 */
final class PostfachNichtVerfuegbar extends \RuntimeException
{
    public static function wegen(\Throwable $ursache): self
    {
        return new self('Postfach nicht verfügbar ('.$ursache::class.').');
    }
}
