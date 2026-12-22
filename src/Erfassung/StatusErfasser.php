<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Erfassung;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use ITHilbert\Alerts\Application\MeldeAlert;
use ITHilbert\Alerts\Application\Protokoll;
use ITHilbert\Alerts\Application\Schalter;
use ITHilbert\Alerts\Domain\AlertQuelle;
use ITHilbert\Alerts\Domain\Fingerabdruck;
use ITHilbert\Alerts\Domain\Vorfall;

final class StatusErfasser
{
    public function __construct(
        private readonly MeldeAlert $meldeAlert,
        private readonly NichtGefundenErfasser $nichtGefunden,
        private readonly Repository $config,
        private readonly Protokoll $logger,
    ) {}

    public function behandle(RequestHandled $ereignis): void
    {
        if (! Schalter::an($this->config, 'alerts.enabled', true)) {
            return;
        }

        $status = $ereignis->response->getStatusCode();
        $request = $ereignis->request;

        if ($status === 404 && Schalter::an($this->config, 'alerts.erfassung.http_404', true)) {
            $this->nichtGefunden->behandle($request, $this->herkunft($request));
        } elseif ($status === 403 && Schalter::an($this->config, 'alerts.erfassung.http_403', true) && $this->angemeldet($request)) {
            $this->meldeVerboten($request);
        }
    }

    private function meldeVerboten(Request $request): void
    {
        // Lesbar ist nur das Muster; der Hash kommt aus dem Pfad, damit jede Seite für sich gedrosselt wird.
        $pfad = $request->getPathInfo();

        $this->meldeAlert->ausfuehren(new Vorfall(
            fingerabdruck: Fingerabdruck::abgeleitet(AlertQuelle::Verboten->value, Adressmuster::pfad($request) ?? '', $pfad),
            quelle: AlertQuelle::Verboten,
            titel: 'Zugriff verweigert (403)',
            url: $request->url(),
            details: $this->herkunft($request)->details(),
            urlMuster: Adressmuster::url($request),
        ));
    }

    private function herkunft(Request $request): Herkunft
    {
        return Herkunft::aus($request, Schalter::an($this->config, 'alerts.erfassung.ip_kuerzen', false));
    }

    private function angemeldet(Request $request): bool
    {
        try {
            return $request->user() !== null;
        } catch (\Throwable $e) {
            $this->logger->warning('Alerts: Anmeldestatus nicht prüfbar ('.$e::class.').');

            return false;
        }
    }
}
