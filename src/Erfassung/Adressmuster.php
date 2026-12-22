<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Erfassung;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/** Adresse einer Anfrage ohne Parameterwerte: das Routen-Muster, ohne Parameter der Pfad. */
final class Adressmuster
{
    /** `null`, wenn (noch) keine Route gefunden ist. */
    public static function pfad(Request $anfrage): ?string
    {
        $route = $anfrage->route();

        if (! $route instanceof Route) {
            return null;
        }

        return str_contains($route->uri(), '{') ? '/'.ltrim($route->uri(), '/') : $anfrage->getPathInfo();
    }

    public static function url(Request $anfrage): ?string
    {
        $pfad = self::pfad($anfrage);

        return $pfad === null ? null : rtrim($anfrage->root().$pfad, '/');
    }
}
