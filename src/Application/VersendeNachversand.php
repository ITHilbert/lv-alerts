<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use ITHilbert\Alerts\Domain\AbgelegteMeldung;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Exceptions\NachversandablageNichtVerfuegbar;
use ITHilbert\Alerts\Exceptions\VersandGescheitert;

/**
 * Bewahrt gescheiterte Meldungen auf und verschickt sie später, älteste fällige zuerst.
 * Einmaligkeit kommt aus dem einzelnen Entnehmen vor dem Versand; die Drosselung ist hier schon durchlaufen.
 */
final class VersendeNachversand
{
    public function __construct(
        private readonly Nachversandablage $ablage,
        private readonly AlertVersand $versand,
        private readonly Versandschutz $schutz,
        private readonly Repository $config,
        private readonly Protokoll $logger,
    ) {}

    /** Wirft nie; was nicht abgelegt werden kann, steht mit Fingerabdruck im Log. */
    public function legeAb(Alert $alert): void
    {
        $this->lege(new AbgelegteMeldung($alert));
    }

    private function lege(AbgelegteMeldung $meldung): void
    {
        $fingerabdruck = $meldung->alert->vorfall->fingerabdruck->wert;

        try {
            if (! $this->ablage->ablegen($meldung)) {
                $this->logger->warning('Alerts: Meldung "'.$fingerabdruck.'" geht verloren, die Nachversandablage ist voll.');
            }
        } catch (NachversandablageNichtVerfuegbar $e) {
            $this->logger->warning('Alerts: Meldung "'.$fingerabdruck.'" geht verloren: '.$e->getMessage());
        }
    }

    /** Für den Scheduler: Eine Störung hier darf nicht den ganzen Scheduler-Lauf abbrechen. */
    public function stehtAn(): bool
    {
        try {
            return $this->ablage->hatFaelliges();
        } catch (NachversandablageNichtVerfuegbar $e) {
            $this->logger->warning('Alerts: Nachversand nicht prüfbar: '.$e->getMessage());

            return false;
        }
    }

    /** @return bool false, wenn ein Versand gescheitert oder die Ablage gestört ist; die Ursache steht im Log */
    public function ausfuehren(): bool
    {
        if (! Schalter::an($this->config, 'alerts.enabled', true)) {
            return true;
        }

        return $this->schutz->waehrend(function (): bool {
            try {
                while (($meldung = $this->ablage->entnimm()) !== null) {
                    if (! $this->verschicke($meldung)) {
                        return false;
                    }
                }
            } catch (NachversandablageNichtVerfuegbar $e) {
                $this->logger->warning('Alerts: Nachversand nicht möglich: '.$e->getMessage());

                return false;
            }

            return true;
        });
    }

    private function verschicke(AbgelegteMeldung $meldung): bool
    {
        try {
            $this->versand->sende($meldung->alert);

            return true;
        } catch (VersandGescheitert) {
            // Jeder Kanalfehler steht schon im Log.
        } catch (\Throwable $e) {
            $this->logger->warning('Alerts: Nachversand gescheitert ('.$e::class.').');
        }

        $this->lege($meldung->nachFehlschlag(CarbonImmutable::now()));

        return false;
    }
}
