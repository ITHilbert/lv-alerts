<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;

/** Lesen und Schreiben unter einer Cache-Sperre, wenn der Store Sperren kann. */
final class CacheSperre
{
    /**
     * @template T
     *
     * @param  \Closure(): T  $arbeit
     * @return T
     */
    public static function exklusiv(Cache $cache, string $sperre, \Closure $arbeit): mixed
    {
        $store = $cache instanceof CacheRepository ? $cache->getStore() : null;

        if ($store instanceof LockProvider) {
            return $store->lock($sperre, 5)->block(2, $arbeit);
        }

        return $arbeit();
    }
}
