<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Domain\Vorfall;
use ITHilbert\Alerts\Exceptions\VersandGescheitert;

/** Nimmt einen Vorfall sofort auf; Sperre, Aufbau und Versand laufen in einer Web-Anfrage erst nach der Antwort. */
final class MeldeAlert
{
    private const MAX_FEHLERTEXT = 2000;

    public function __construct(
        private readonly Repository $config,
        private readonly Drosselung $drosselung,
        private readonly AlertVersand $versand,
        private readonly FreigabeLinks $links,
        private readonly Aufschub $aufschub,
        private readonly Versandschutz $schutz,
        private readonly VersendeNachversand $nachversand,
        private readonly Protokoll $logger,
    ) {}

    public function ausfuehren(Vorfall $vorfall): void
    {
        // Der Schutz wird nur hier geprüft: Schon Vorgemerktes soll auch dann noch rausgehen, wenn ein Versand mit exit abbrach.
        if (! Schalter::an($this->config, 'alerts.enabled', true) || $this->schutz->aktiv()) {
            return;
        }

        $vorfall = $this->gekuerzt($vorfall);
        $zeitpunkt = CarbonImmutable::now();

        $this->aufschub->nachAntwort(function () use ($vorfall, $zeitpunkt): void {
            $this->schutz->waehrend(fn () => $this->verarbeite($vorfall, $zeitpunkt));
        });
    }

    private function verarbeite(Vorfall $vorfall, CarbonImmutable $zeitpunkt): void
    {
        try {
            $wiederholungen = $this->drosselung->betrete($vorfall->fingerabdruck);

            if ($wiederholungen !== null) {
                $this->verschicke($this->baue($vorfall, $wiederholungen, $zeitpunkt));
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Alerts: Meldung konnte nicht verarbeitet werden ('.$e::class.').');
        }
    }

    private function verschicke(Alert $alert): void
    {
        try {
            $this->versand->sende($alert);
        } catch (\Throwable $e) {
            // Bei VersandGescheitert steht jeder Kanalfehler schon im Log.
            if (! $e instanceof VersandGescheitert) {
                $this->logger->warning('Alerts: Meldung konnte nicht verschickt werden ('.$e::class.').');
            }

            $this->nachversand->legeAb($alert);

            return;
        }

        // Der Versand geht wieder: Abgelegtes nachholen, damit es auch ohne Cron ankommt.
        $this->nachversand->ausfuehren();
    }

    private function gekuerzt(Vorfall $vorfall): Vorfall
    {
        if ($vorfall->fehlertext === null || mb_strlen($vorfall->fehlertext) <= self::MAX_FEHLERTEXT) {
            return $vorfall;
        }

        return new Vorfall(
            $vorfall->fingerabdruck,
            $vorfall->quelle,
            $vorfall->titel,
            mb_substr($vorfall->fehlertext, 0, self::MAX_FEHLERTEXT).'…',
            $vorfall->ort,
            $vorfall->url,
            $vorfall->details,
            $vorfall->dringend,
            $vorfall->urlMuster,
        );
    }

    private function baue(Vorfall $vorfall, int $wiederholungen, CarbonImmutable $zeitpunkt): Alert
    {
        return new Alert(
            vorfall: $vorfall,
            projekt: (string) $this->config->get('app.name'),
            umgebung: (string) $this->config->get('app.env'),
            wiederholungen: $wiederholungen,
            zeitpunkt: $zeitpunkt,
            freigabeLink: $this->links->erzeuge($vorfall->fingerabdruck),
        );
    }
}
