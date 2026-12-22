<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

interface AktuelleAnfrage
{
    /** URL der laufenden HTTP-Anfrage ohne Query-String; null außerhalb von HTTP. */
    public function url(): ?string;

    /**
     * Wie `url()`, bei Routen mit Parametern aber das Muster (`…/file/{hash}/{name}`) statt der Werte, für Kanäle bei Drittanbietern.
     * null auch dann, wenn die Anfrage (noch) keine Route hat: Der Pfad könnte personenbezogene Angaben enthalten.
     */
    public function urlMuster(): ?string;
}
