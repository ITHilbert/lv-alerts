<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use ITHilbert\Alerts\Application\AktuelleAnfrage;
use ITHilbert\Alerts\Erfassung\Adressmuster;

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

        return $anfrage === null ? null : Adressmuster::url($anfrage);
    }
}
