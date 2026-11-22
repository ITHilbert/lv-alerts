<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Exceptions;

/** Bewusst ohne URL, Topic, Token und Fremdtext: die Meldung landet im Log. */
final class NtfyVersandFehlgeschlagen extends \RuntimeException
{
    public static function status(int $status): self
    {
        return new self('ntfy antwortete mit HTTP '.$status.'.');
    }

    public static function verbindung(string $ursache): self
    {
        return new self('ntfy nicht erreichbar ('.$ursache.').');
    }
}
