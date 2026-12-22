<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use ITHilbert\Alerts\Application\Tagessammlung404;
use ITHilbert\Alerts\Domain\Aufruf404;
use ITHilbert\Alerts\Domain\SammelPfad404;
use ITHilbert\Alerts\Domain\Tagesstand404;
use ITHilbert\Alerts\Exceptions\TagessammlungNichtVerfuegbar;

/**
 * Tagessammlung im Cache-Store der Drosselung: ein Eintrag je Tag, Ablauf 3 Tage nach dem Tag.
 * Quellen (IP · User-Agent) nur verschlüsselt, nie im Schlüssel.
 *
 * Eintrag: ['ohne_pfad' => int, 'pfade' => [pfad => ['n' => int, 'eigen' => bool, 'referer' => list<?string>, 'quellen' => list<string>]]]
 */
final class CacheTagessammlung404 implements Tagessammlung404
{
    private const MAX_PFADE = 1000;

    private const MAX_JE_PFAD = 3;

    private const UNLESBAR = 'nicht lesbar';

    public function __construct(
        private readonly Factory $caches,
        private readonly Config $config,
        private readonly StringEncrypter $encrypter,
    ) {}

    public function merke(CarbonImmutable $tag, Aufruf404 $aufruf): void
    {
        $this->sicher(function () use ($tag, $aufruf): void {
            $cache = $this->cache();
            $schluessel = $this->schluessel($tag);

            CacheSperre::exklusiv($cache, $schluessel.'-sperre', function () use ($cache, $schluessel, $tag, $aufruf): void {
                $stand = $this->roh($cache, $schluessel);
                $pfade = $stand['pfade'];

                if (! isset($pfade[$aufruf->pfad]) && count($pfade) >= self::MAX_PFADE) {
                    $stand['ohne_pfad']++;
                } else {
                    $pfade[$aufruf->pfad] = $this->ergaenzt($pfade[$aufruf->pfad] ?? null, $aufruf);
                    $stand['pfade'] = $pfade;
                }

                $cache->put($schluessel, $stand, $this->ablauf($tag));
            });
        });
    }

    public function lies(CarbonImmutable $tag): Tagesstand404
    {
        return $this->tagesstand($this->sicher(fn (): array => $this->roh($this->cache(), $this->schluessel($tag))));
    }

    public function entnimm(CarbonImmutable $tag): Tagesstand404
    {
        $stand = $this->sicher(function () use ($tag): array {
            $cache = $this->cache();
            $schluessel = $this->schluessel($tag);

            // Dieselbe Sperre wie merke(): Lesen und Leeren in einem Schritt, kein 404 geht dazwischen verloren.
            return CacheSperre::exklusiv($cache, $schluessel.'-sperre', function () use ($cache, $schluessel): array {
                $stand = $this->roh($cache, $schluessel);
                $cache->forget($schluessel);

                return $stand;
            });
        });

        return $this->tagesstand($stand);
    }

    public function legeZurueck(CarbonImmutable $tag, Tagesstand404 $stand): void
    {
        $this->sicher(function () use ($tag, $stand): void {
            $cache = $this->cache();
            $schluessel = $this->schluessel($tag);

            CacheSperre::exklusiv($cache, $schluessel.'-sperre', function () use ($cache, $schluessel, $tag, $stand): void {
                $roh = $this->roh($cache, $schluessel);
                $roh['ohne_pfad'] += $stand->nichtGemerkteAufrufe;

                foreach ($stand->pfade as $pfad) {
                    if (! isset($roh['pfade'][$pfad->pfad]) && count($roh['pfade']) >= self::MAX_PFADE) {
                        $roh['ohne_pfad'] += $pfad->aufrufe;
                    } else {
                        $roh['pfade'][$pfad->pfad] = $this->zusammengefuehrt($pfad, $roh['pfade'][$pfad->pfad] ?? null);
                    }
                }

                $cache->put($schluessel, $roh, $this->ablauf($tag));
            });
        });
    }

    /**
     * @param  array{n: int, eigen: bool, referer: list<string|null>, quellen: list<string>}|null  $eintrag
     * @return array{n: int, eigen: bool, referer: list<string|null>, quellen: list<string>}
     */
    private function zusammengefuehrt(SammelPfad404 $pfad, ?array $eintrag): array
    {
        $eintrag ??= ['n' => 0, 'eigen' => false, 'referer' => [], 'quellen' => []];
        $referer = array_values(array_unique([...$pfad->referer, ...$eintrag['referer']], SORT_REGULAR));
        $quellen = array_values(array_unique([...$pfad->quellen, ...array_map($this->entschluesselt(...), $eintrag['quellen'])]));

        return [
            'n' => $pfad->aufrufe + $eintrag['n'],
            'eigen' => $pfad->eigenerToterLink || $eintrag['eigen'],
            'referer' => array_slice($referer, 0, self::MAX_JE_PFAD),
            'quellen' => array_map($this->encrypter->encryptString(...), array_slice($quellen, 0, self::MAX_JE_PFAD)),
        ];
    }

    private function ablauf(CarbonImmutable $tag): CarbonImmutable
    {
        return $tag->startOfDay()->addDays(self::AUFBEWAHRUNG_TAGE + 1);
    }

    /** @param array{ohne_pfad: int, pfade: array<string, array{n: int, eigen: bool, referer: list<string|null>, quellen: list<string>}>} $stand */
    private function tagesstand(array $stand): Tagesstand404
    {
        $pfade = [];

        foreach ($stand['pfade'] as $pfad => $eintrag) {
            $pfade[] = new SammelPfad404(
                pfad: (string) $pfad,
                aufrufe: $eintrag['n'],
                eigenerToterLink: $eintrag['eigen'],
                referer: $eintrag['referer'],
                quellen: array_map($this->entschluesselt(...), $eintrag['quellen']),
            );
        }

        return new Tagesstand404($pfade, $stand['ohne_pfad']);
    }

    /**
     * @param  array{n: int, eigen: bool, referer: list<string|null>, quellen: list<string>}|null  $eintrag
     * @return array{n: int, eigen: bool, referer: list<string|null>, quellen: list<string>}
     */
    private function ergaenzt(?array $eintrag, Aufruf404 $aufruf): array
    {
        $eintrag ??= ['n' => 0, 'eigen' => false, 'referer' => [], 'quellen' => []];

        if (count($eintrag['referer']) < self::MAX_JE_PFAD && ! in_array($aufruf->referer, $eintrag['referer'], true)) {
            $eintrag['referer'][] = $aufruf->referer;
        }

        // Verschlüsselte Werte sind nie gleich; zum Vergleich werden die (höchstens 2) vorhandenen entschlüsselt.
        if (count($eintrag['quellen']) < self::MAX_JE_PFAD
            && ! in_array($aufruf->quelle, array_map($this->entschluesselt(...), $eintrag['quellen']), true)) {
            $eintrag['quellen'][] = $this->encrypter->encryptString($aufruf->quelle);
        }

        return [
            'n' => $eintrag['n'] + 1,
            'eigen' => $eintrag['eigen'] || $aufruf->eigenerToterLink,
            'referer' => $eintrag['referer'],
            'quellen' => $eintrag['quellen'],
        ];
    }

    /** @return array{ohne_pfad: int, pfade: array<string, array{n: int, eigen: bool, referer: list<string|null>, quellen: list<string>}>} */
    private function roh(Cache $cache, string $schluessel): array
    {
        $stand = $cache->get($schluessel);
        $leer = ['ohne_pfad' => 0, 'pfade' => []];

        if (! is_array($stand) || ! is_int($stand['ohne_pfad'] ?? null) || ! is_array($stand['pfade'] ?? null)) {
            return $leer;
        }

        $pfade = [];

        foreach ($stand['pfade'] as $pfad => $eintrag) {
            if (is_array($eintrag) && is_int($eintrag['n'] ?? null) && is_array($eintrag['referer'] ?? null) && is_array($eintrag['quellen'] ?? null)) {
                $pfade[(string) $pfad] = [
                    'n' => $eintrag['n'],
                    'eigen' => ($eintrag['eigen'] ?? false) === true,
                    'referer' => array_values(array_filter($eintrag['referer'], static fn (mixed $r): bool => $r === null || is_string($r))),
                    'quellen' => array_values(array_filter($eintrag['quellen'], 'is_string')),
                ];
            }
        }

        return ['ohne_pfad' => $stand['ohne_pfad'], 'pfade' => $pfade];
    }

    private function entschluesselt(string $wert): string
    {
        try {
            return $this->encrypter->decryptString($wert);
        } catch (DecryptException) {
            return self::UNLESBAR; // z. B. nach Wechsel des APP_KEY
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $arbeit
     * @return T
     *
     * @throws TagessammlungNichtVerfuegbar
     */
    private function sicher(\Closure $arbeit): mixed
    {
        try {
            return $arbeit();
        } catch (\Throwable $e) {
            throw TagessammlungNichtVerfuegbar::wegen($e);
        }
    }

    private function cache(): Cache
    {
        $store = $this->config->get('alerts.drosselung.store');

        return $this->caches->store(is_string($store) && $store !== '' ? $store : null);
    }

    private function schluessel(CarbonImmutable $tag): string
    {
        return (string) $this->config->get('alerts.drosselung.prefix', 'alerts').'.404-sammlung.'.$tag->format('Y-m-d');
    }
}
