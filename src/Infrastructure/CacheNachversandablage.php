<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Encryption\StringEncrypter;
use ITHilbert\Alerts\Application\Nachversandablage;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Exceptions\NachversandablageNichtVerfuegbar;
use Psr\Log\LoggerInterface;

/**
 * Ablage im Cache-Store der Drosselung: ein Eintrag mit allen Meldungen, älteste zuerst.
 * Offen steht nur der Zeitpunkt (Mikrosekunden seit 1970), die Meldung selbst ist verschlüsselt.
 *
 * Eintrag: list<['zeit' => int, 'daten' => string]>
 */
final class CacheNachversandablage implements Nachversandablage
{
    private const MIKRO = 1_000_000;

    private const FRIST_SEKUNDEN = self::AUFBEWAHRUNG_TAGE * 86400;

    /** Der Encrypter kommt erst bei Bedarf aus dem Container: Ohne APP_KEY wirft er schon beim Auflösen, und genau das soll noch gemeldet werden. */
    public function __construct(
        private readonly Factory $caches,
        private readonly Config $config,
        private readonly Container $container,
        private readonly LoggerInterface $logger,
    ) {}

    public function ablegen(Alert $alert): bool
    {
        return $this->sicher(function () use ($alert): bool {
            $eintrag = [
                'zeit' => $this->mikrosekunden($alert->zeitpunkt),
                'daten' => $this->encrypter()->encryptString(AlertJson::aus($alert)),
            ];

            return $this->exklusiv(function (Cache $cache) use ($eintrag): bool {
                $eintraege = $this->gueltige($cache);

                if (count($eintraege) >= self::MAX_MELDUNGEN) {
                    return false;
                }

                $eintraege[] = $eintrag;
                usort($eintraege, static fn (array $a, array $b): int => $a['zeit'] <=> $b['zeit']);
                $this->schreibe($cache, $eintraege);

                return true;
            });
        });
    }

    public function entnimm(): ?Alert
    {
        [$alert, $unlesbar] = $this->sicher(function (): array {
            $encrypter = $this->encrypter();

            return $this->exklusiv(function (Cache $cache) use ($encrypter): array {
                $eintraege = $this->gueltige($cache);
                $alert = null;
                $unlesbar = 0;

                if ($eintraege === []) {
                    return [null, 0]; // Verfallenes räumt der Ablauf des Eintrags weg
                }

                while ($alert === null && ($eintrag = array_shift($eintraege)) !== null) {
                    $alert = $this->entschluesselt($encrypter, $eintrag['daten']);
                    $unlesbar += $alert === null ? 1 : 0;
                }

                $this->schreibe($cache, $eintraege);

                return [$alert, $unlesbar];
            });
        });

        if ($unlesbar > 0) {
            $this->logger->warning('Alerts: '.$unlesbar.' nicht lesbare Meldung(en) aus der Nachversandablage verworfen (z. B. neuer APP_KEY).');
        }

        return $alert;
    }

    public function istLeer(): bool
    {
        return $this->sicher(fn (): bool => $this->gueltige($this->cache()) === []);
    }

    private function entschluesselt(StringEncrypter $encrypter, string $daten): ?Alert
    {
        try {
            return AlertJson::lies($encrypter->decryptString($daten));
        } catch (\Throwable) {
            return null; // der Aufrufer zählt und protokolliert
        }
    }

    /** @return list<array{zeit: int, daten: string}> ohne Verfallenes */
    private function gueltige(Cache $cache): array
    {
        $eintraege = $cache->get($this->schluessel());
        $grenze = $this->mikrosekunden(CarbonImmutable::now()) - self::FRIST_SEKUNDEN * self::MIKRO;

        return array_values(array_filter(
            is_array($eintraege) ? $eintraege : [],
            static fn (mixed $e): bool => is_array($e) && is_int($e['zeit'] ?? null) && is_string($e['daten'] ?? null) && $e['zeit'] > $grenze,
        ));
    }

    /** @param list<array{zeit: int, daten: string}> $eintraege sortiert nach Zeit */
    private function schreibe(Cache $cache, array $eintraege): void
    {
        if ($eintraege === []) {
            $geschrieben = $cache->forget($this->schluessel());
        } else {
            $alter = $this->mikrosekunden(CarbonImmutable::now()) - $eintraege[array_key_last($eintraege)]['zeit'];
            $geschrieben = $cache->put($this->schluessel(), $eintraege, max(1, self::FRIST_SEKUNDEN - intdiv($alter, self::MIKRO)));
        }

        // Sonst ginge eine Meldung still verloren (ablegen) oder mehrfach raus (entnehmen).
        if (! $geschrieben) {
            throw new \RuntimeException('Cache nimmt den Eintrag nicht an.');
        }
    }

    private function mikrosekunden(CarbonImmutable $zeitpunkt): int
    {
        return (int) $zeitpunkt->format('Uu');
    }

    /**
     * @template T
     *
     * @param  \Closure(Cache): T  $arbeit
     * @return T
     */
    private function exklusiv(\Closure $arbeit): mixed
    {
        $cache = $this->cache();

        return CacheSperre::exklusiv($cache, $this->schluessel().'-sperre', static fn (): mixed => $arbeit($cache));
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $arbeit
     * @return T
     *
     * @throws NachversandablageNichtVerfuegbar
     */
    private function sicher(\Closure $arbeit): mixed
    {
        try {
            return $arbeit();
        } catch (\Throwable $e) {
            throw NachversandablageNichtVerfuegbar::wegen($e);
        }
    }

    private function encrypter(): StringEncrypter
    {
        return $this->container->make(StringEncrypter::class);
    }

    private function cache(): Cache
    {
        $store = $this->config->get('alerts.drosselung.store');

        return $this->caches->store(is_string($store) && $store !== '' ? $store : null);
    }

    private function schluessel(): string
    {
        return (string) $this->config->get('alerts.drosselung.prefix', 'alerts').'.nachversand';
    }
}
