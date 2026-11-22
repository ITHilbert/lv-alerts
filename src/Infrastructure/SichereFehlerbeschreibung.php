<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

/** Beschreibt eine Exception fürs Log, ohne Geheimnisse (Bot-Token, ntfy-Token, ntfy-URL) preiszugeben (Fehlertexte enthalten oft die URL). */
final class SichereFehlerbeschreibung
{
    public static function von(\Throwable $e, ?string ...$geheimnisse): string
    {
        $text = $e->getMessage();

        foreach ($geheimnisse as $geheimnis) {
            if ($geheimnis !== null && $geheimnis !== '') {
                $text = str_replace($geheimnis, '***', $text);
            }
        }

        $text = (string) preg_replace('#bot\d+:[A-Za-z0-9_-]+#', 'bot***', $text);

        return $e::class.': '.mb_strimwidth($text, 0, 300, '…');
    }
}
