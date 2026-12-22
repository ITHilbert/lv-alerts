<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Erfassung;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ITHilbert\Alerts\Application\MeldeAlert;
use ITHilbert\Alerts\Application\Protokoll;
use ITHilbert\Alerts\Application\Tagessammlung404;
use ITHilbert\Alerts\Domain\AlertQuelle;
use ITHilbert\Alerts\Domain\Aufruf404;
use ITHilbert\Alerts\Domain\Fingerabdruck;
use ITHilbert\Alerts\Domain\Vorfall;
use ITHilbert\Alerts\Exceptions\TagessammlungNichtVerfuegbar;

/**
 * Ordnet einen 404 ein: dringender Pfad → sofortige Meldung; Scanner- oder ignorierter Pfad → nichts;
 * sonst in die Tagessammlung für die Sammelmail.
 */
final class NichtGefundenErfasser
{
    private const MAX_PFAD = 300;

    private const MAX_URL = 200;

    public function __construct(
        private readonly MeldeAlert $meldeAlert,
        private readonly Tagessammlung404 $sammlung,
        private readonly Repository $config,
        private readonly Protokoll $logger,
    ) {}

    public function behandle(Request $request, Herkunft $herkunft): void
    {
        $referer = $this->bereinigteUrl((string) $request->headers->get('referer'));

        // Die Liste der dringenden Pfade gibt das Projekt bewusst vor, sie geht Scanner- und Ignorierliste vor.
        if ($this->passt($request, 'alerts.erfassung.http_404_dringend', normalisieren: true)) {
            $this->meldeDringend($request, $referer, $herkunft);

            return;
        }

        if ($this->passt($request, 'alerts.erfassung.http_404_ignorieren') || $this->passt($request, 'alerts.erfassung.http_404_scanner')) {
            return;
        }

        $details = $herkunft->details();

        try {
            $this->sammlung->merke($this->heute(), new Aufruf404(
                pfad: mb_strimwidth(rawurldecode($request->getPathInfo()), 0, self::MAX_PFAD, '…'),
                referer: $referer,
                eigenerToterLink: $this->eigenerToterLink($request, $referer),
                quelle: $details['IP'].' · '.$details['User-Agent'],
            ));
        } catch (TagessammlungNichtVerfuegbar $e) {
            $this->logger->warning('Alerts: 404 nicht gesammelt – '.$e->getMessage());
        }
    }

    private function meldeDringend(Request $request, ?string $referer, Herkunft $herkunft): void
    {
        $pfad = $request->getPathInfo();

        $this->meldeAlert->ausfuehren(new Vorfall(
            fingerabdruck: Fingerabdruck::abgeleitet(AlertQuelle::NichtGefunden->value, $pfad, $pfad),
            quelle: AlertQuelle::NichtGefunden,
            titel: 'Seite nicht gefunden (404)',
            url: $request->url(),
            details: [...($referer !== null ? ['Referer' => $referer] : []), ...$herkunft->details()],
            dringend: true,
            urlMuster: $request->url(),
        ));
    }

    /** Referer der eigenen Domain, dessen Pfad nicht der angefragte ist (eine 404-Seite kann nicht auf sich verlinken). */
    private function eigenerToterLink(Request $request, ?string $referer): bool
    {
        $appHost = parse_url((string) $this->config->get('app.url'), PHP_URL_HOST);

        if ($referer === null || ! is_string($appHost) || strcasecmp((string) parse_url($referer, PHP_URL_HOST), $appHost) !== 0) {
            return false;
        }

        return $this->normalisierterPfad((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH))
            !== $this->normalisierterPfad($request->getPathInfo());
    }

    /** Muster wie bei Request::is(): ohne führenden /, * als Platzhalter, Groß-/Kleinschreibung egal, dekodierter Pfad. */
    private function passt(Request $request, string $schluessel, bool $normalisieren = false): bool
    {
        $eintraege = array_filter((array) $this->config->get($schluessel, []), 'is_string');

        if ($normalisieren) {
            // Wie bei ALERTS_404_DRINGEND: führender / und Leerzeichen egal, auch als Array in config/alerts.php.
            $eintraege = array_map(static fn (string $eintrag): string => ltrim(trim($eintrag), '/'), $eintraege);
        }

        $muster = array_values(array_filter($eintraege, static fn (string $eintrag): bool => $eintrag !== ''));

        return $muster !== [] && Str::is($muster, $request->decodedPath(), true);
    }

    /** Kalendertag des Eintreffens in `app.timezone`. */
    private function heute(): CarbonImmutable
    {
        $zone = $this->config->get('app.timezone');

        return CarbonImmutable::now(is_string($zone) && $zone !== '' ? $zone : null)->startOfDay();
    }

    private function normalisierterPfad(string $pfad): string
    {
        return rtrim(mb_strtolower(rawurldecode($pfad)), '/');
    }

    private function bereinigteUrl(string $url): ?string
    {
        $teile = parse_url($url);

        if (! is_array($teile) || ! in_array($teile['scheme'] ?? '', ['http', 'https'], true) || ! isset($teile['host'])) {
            return null;
        }

        return mb_strimwidth(
            $teile['scheme'].'://'.$teile['host'].(isset($teile['port']) ? ':'.$teile['port'] : '').($teile['path'] ?? ''),
            0,
            self::MAX_URL,
            '…',
        );
    }
}
