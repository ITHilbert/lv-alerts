<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Routing\Route;
use ITHilbert\Alerts\Application\AktuelleAnfrage;

final class LaravelAktuelleAnfrage implements AktuelleAnfrage
{
    public function __construct(private readonly AnfrageHalter $halter) {}

    public function url(): ?string
    {
        return $this->halter->anfrage()?->url();
    }

    public function urlMuster(): ?string
    {
        $anfrage = $this->halter->anfrage();
        $route = $anfrage?->route();

        if ($anfrage === null || ! $route instanceof Route) {
            return null;
        }

        return str_contains($route->uri(), '{') ? $anfrage->root().'/'.ltrim($route->uri(), '/') : $anfrage->url();
    }
}
