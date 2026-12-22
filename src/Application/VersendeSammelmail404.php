<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Domain\AlertQuelle;
use ITHilbert\Alerts\Domain\Fingerabdruck;
use ITHilbert\Alerts\Domain\Sammelbericht404;
use ITHilbert\Alerts\Domain\Vorfall;
use ITHilbert\Alerts\Exceptions\TagessammlungNichtVerfuegbar;
use ITHilbert\Alerts\Exceptions\VersandGescheitert;

/**
 * Verschickt die 404-Sammelmail eines Tages über die Kanäle der Quelle 404 und leert danach die Sammlung.
 * Scheitert der Versand auf allen Kanälen, kommt die Sammlung zurück und der nächste tägliche Lauf holt sie nach.
 * Ohne Drosselung: Einmaligkeit kommt aus dem Entnehmen (Lesen und Leeren in einem Schritt), so blockiert keine 24-h-Sperre eines anderen Tages.
 */
final class VersendeSammelmail404
{
    private const STANDARD_PFADE = 100;

    public function __construct(
        private readonly Tagessammlung404 $sammlung,
        private readonly AlertVersand $versand,
        private readonly Repository $config,
    ) {}

    /**
     * Tage des täglichen Laufs, ältester zuerst: Nachzuholendes, dann der Vortag. Der erste Tag ist bereits abgelaufen;
     * ihn zu entnehmen löscht ihn auch in Stores, die Abgelaufenes erst beim Zugriff entfernen (file, database).
     *
     * @return list<CarbonImmutable>
     */
    public function tageBis(CarbonImmutable $vortag): array
    {
        return array_map(
            static fn (int $zurueck): CarbonImmutable => $vortag->subDays($zurueck),
            range(Tagessammlung404::AUFBEWAHRUNG_TAGE, 0),
        );
    }

    /**
     * @return Sammelbericht404|null null, wenn es an dem Tag keine 404 gab
     *
     * @throws TagessammlungNichtVerfuegbar
     * @throws VersandGescheitert die Sammlung des Tages ist dann wieder abgelegt
     */
    public function ausfuehren(CarbonImmutable $tag): ?Sammelbericht404
    {
        $stand = $this->sammlung->entnimm($tag);

        if ($stand->istLeer()) {
            return null;
        }

        $bericht = Sammelbericht404::aus($stand, $tag, $this->grenze());

        try {
            $this->versand->sende($this->alert($bericht, $tag));
        } catch (VersandGescheitert $e) {
            $this->sammlung->legeZurueck($tag, $stand);

            throw $e;
        }

        return $bericht;
    }

    private function alert(Sammelbericht404 $bericht, CarbonImmutable $tag): Alert
    {
        return new Alert(
            vorfall: new Vorfall(
                fingerabdruck: Fingerabdruck::abgeleitet(AlertQuelle::NichtGefunden->value, 'sammelmeldung', 'sammelmeldung|'.$tag->format('Y-m-d')),
                quelle: AlertQuelle::NichtGefunden,
                titel: $bericht->titel(),
            ),
            projekt: (string) $this->config->get('app.name'),
            umgebung: (string) $this->config->get('app.env'),
            wiederholungen: 0,
            zeitpunkt: CarbonImmutable::now(),
            freigabeLink: '',
            sammelbericht: $bericht,
        );
    }

    private function grenze(): int
    {
        $wert = $this->config->get('alerts.erfassung.http_404_sammelmail.pfade', self::STANDARD_PFADE);

        return is_numeric($wert) && (int) $wert > 0 ? (int) $wert : self::STANDARD_PFADE;
    }
}
