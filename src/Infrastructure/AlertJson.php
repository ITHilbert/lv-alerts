<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Carbon\CarbonImmutable;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Domain\AlertQuelle;
use ITHilbert\Alerts\Domain\Fingerabdruck;
use ITHilbert\Alerts\Domain\Vorfall;

/** Alert als JSON und zurück, für die Ablage ohne PHP-Objekte. Ohne Sammelbericht: Die 404-Sammelmail holt sich selbst nach. */
final class AlertJson
{
    private const ZEITFORMAT = 'Y-m-d\TH:i:s.uP';

    public static function aus(Alert $alert): string
    {
        $vorfall = $alert->vorfall;

        return json_encode([
            'fingerabdruck' => $vorfall->fingerabdruck->wert,
            'quelle' => $vorfall->quelle->value,
            'titel' => $vorfall->titel,
            'fehlertext' => $vorfall->fehlertext,
            'ort' => $vorfall->ort,
            'url' => $vorfall->url,
            // INF und NAN kennt JSON nicht; als Text sehen sie in der Meldung gleich aus.
            'details' => array_map(static fn (mixed $wert): mixed => is_float($wert) && ! is_finite($wert) ? (string) $wert : $wert, $vorfall->details),
            'dringend' => $vorfall->dringend,
            'url_muster' => $vorfall->urlMuster,
            'projekt' => $alert->projekt,
            'umgebung' => $alert->umgebung,
            'wiederholungen' => $alert->wiederholungen,
            'zeitpunkt' => $alert->zeitpunkt->format(self::ZEITFORMAT),
            'zeitzone' => $alert->zeitpunkt->getTimezone()->getName(),
            'freigabe_link' => $alert->freigabeLink,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @throws \Throwable bei jedem Inhalt, der nicht aus {@see aus()} stammt */
    public static function lies(string $json): Alert
    {
        $daten = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return new Alert(
            vorfall: new Vorfall(
                fingerabdruck: new Fingerabdruck($daten['fingerabdruck']),
                quelle: AlertQuelle::from($daten['quelle']),
                titel: $daten['titel'],
                fehlertext: $daten['fehlertext'],
                ort: $daten['ort'],
                url: $daten['url'],
                details: $daten['details'],
                dringend: $daten['dringend'],
                urlMuster: $daten['url_muster'],
            ),
            projekt: $daten['projekt'],
            umgebung: $daten['umgebung'],
            wiederholungen: $daten['wiederholungen'],
            zeitpunkt: CarbonImmutable::parse($daten['zeitpunkt'])->setTimezone($daten['zeitzone']),
            freigabeLink: $daten['freigabe_link'],
        );
    }
}
