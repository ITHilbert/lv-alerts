<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Encryption\StringEncrypter;
use ITHilbert\Alerts\Application\Nachversandablage;
use ITHilbert\Alerts\Application\Protokoll;
use ITHilbert\Alerts\Domain\AbgelegteMeldung;
use ITHilbert\Alerts\Exceptions\NachversandablageNichtVerfuegbar;

/** Ablage im Cache-Store der Drosselung: ein Eintrag mit allen Meldungen als Liste von {@see Ablageeintrag}, älteste zuerst. */
final class CacheNachversandablage implements Nachversandablage
{
    /** Der Encrypter kommt erst bei Bedarf aus dem Container: Ohne APP_KEY wirft er schon beim Auflösen, und genau das soll noch gemeldet werden. */
    public function __construct(
        private readonly Factory $caches,
        private readonly Config $config,
        private readonly Container $container,
        private readonly Protokoll $logger,
    ) {}

    public function ablegen(AbgelegteMeldung $meldung): bool
    {
        return $this->sicher(function () use ($meldung): bool {
            $eintrag = Ablageeintrag::verschluesselt($meldung, $this->encrypter());

            return $this->exklusiv(function (Cache $cache) use ($eintrag): bool {
                $eintraege = $this->gueltige($cache);

                if (count($eintraege) >= self::MAX_MELDUNGEN) {
                    return false;
                }

                $eintraege[] = $eintrag;
                usort($eintraege, static fn (Ablageeintrag $a, Ablageeintrag $b): int => $a->zeit <=> $b->zeit);
                $this->schreibe($cache, $eintraege);

                return true;
            });
        });
    }

    public function entnimm(): ?AbgelegteMeldung
    {
        [$meldung, $unlesbar] = $this->sicher(function (): array {
            $encrypter = $this->encrypter();

            return $this->exklusiv(function (Cache $cache) use ($encrypter): array {
                $eintraege = $this->gueltige($cache);
                $unlesbar = 0;

                foreach ($this->faellige($eintraege) as $stelle => $eintrag) {
                    unset($eintraege[$stelle]);
                    $meldung = $eintrag->meldung($encrypter);

                    if ($meldung !== null) {
                        $this->schreibe($cache, array_values($eintraege));

                        return [$meldung, $unlesbar];
                    }

                    $unlesbar++;
                }

                if ($unlesbar > 0) {
                    $this->schreibe($cache, array_values($eintraege));
                }

                return [null, $unlesbar]; // Verfallenes räumt der Ablauf des Eintrags weg
            });
        });

        if ($unlesbar > 0) {
            $this->logger->warning('Alerts: '.$unlesbar.' nicht lesbare Meldung(en) aus der Nachversandablage verworfen (z. B. neuer APP_KEY).');
        }

        return $meldung;
    }

    public function hatFaelliges(): bool
    {
        return $this->sicher(fn (): bool => $this->faellige($this->gueltige($this->cache())) !== []);
    }

    /**
     * @param  list<Ablageeintrag>  $eintraege
     * @return array<int, Ablageeintrag> mit den Stellen aus $eintraege
     */
    private function faellige(array $eintraege): array
    {
        return array_filter($eintraege, static fn (Ablageeintrag $e): bool => $e->istFaellig());
    }

    /** @return list<Ablageeintrag> ohne Verfallenes, älteste zuerst */
    private function gueltige(Cache $cache): array
    {
        $roh = $cache->get($this->schluessel());
        $eintraege = array_map(Ablageeintrag::ausRoh(...), is_array($roh) ? array_values($roh) : []);

        return array_values(array_filter($eintraege, static fn (?Ablageeintrag $e): bool => $e !== null && $e->restSekunden() > 0));
    }

    /** @param list<Ablageeintrag> $eintraege älteste zuerst */
    private function schreibe(Cache $cache, array $eintraege): void
    {
        $geschrieben = $eintraege === []
            ? $cache->forget($this->schluessel())
            : $cache->put(
                $this->schluessel(),
                array_map(static fn (Ablageeintrag $e): array => $e->roh(), $eintraege),
                max(1, $eintraege[array_key_last($eintraege)]->restSekunden()),
            );

        // Sonst ginge eine Meldung still verloren (ablegen) oder mehrfach raus (entnehmen).
        if (! $geschrieben) {
            throw new \RuntimeException('Cache nimmt den Eintrag nicht an.');
        }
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
