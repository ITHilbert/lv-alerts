<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure\Datenbank;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use ITHilbert\Alerts\Contracts\Postfach;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Domain\PostfachNachricht;
use ITHilbert\Alerts\Exceptions\PostfachNichtVerfuegbar;

/** Postfach in der Tabelle `alerts_postfach`: Ablage für den Kanal `datenbank`, Abholen für den Port {@see Postfach}. */
final class DatenbankPostfach implements Postfach
{
    public const TABELLE = 'alerts_postfach';

    private const MAX_TITEL = 500;

    public function __construct(private readonly ConnectionResolverInterface $datenbanken) {}

    /** @throws PostfachNichtVerfuegbar */
    public function ablegen(Alert $alert, string $text): void
    {
        try {
            $this->verbindung()->table(self::TABELLE)->insert([
                'projekt' => mb_strimwidth($alert->projekt, 0, 255),
                'umgebung' => mb_strimwidth($alert->umgebung, 0, 50),
                'quelle' => $alert->vorfall->quelle->label(),
                'titel' => mb_strimwidth($alert->vorfall->titel, 0, self::MAX_TITEL, '…'),
                'text' => $text,
                'fingerabdruck' => $alert->vorfall->fingerabdruck->wert,
                'zugestellt_am' => null,
                'created_at' => CarbonImmutable::now()->toDateTimeString(),
            ]);
        } catch (\Throwable $e) {
            throw PostfachNichtVerfuegbar::wegen($e);
        }
    }

    /**
     * Jede Zeile wird einzeln mit `zugestellt_am IS NULL` markiert; geliefert wird nur, was dieser
     * Aufruf tatsächlich markiert hat. So stellen zwei gleichzeitige Aufrufe keine Zeile doppelt zu.
     *
     * @return list<PostfachNachricht>
     */
    public function abholen(int $limit = 50): array
    {
        if ($limit < 1) {
            return [];
        }

        $verbindung = $this->verbindung();
        $zeilen = $verbindung->table(self::TABELLE)
            ->whereNull('zugestellt_am')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $jetzt = CarbonImmutable::now()->toDateTimeString();
        $ergebnis = [];

        foreach ($zeilen as $zeile) {
            $markiert = $verbindung->table(self::TABELLE)
                ->where('id', $zeile->id)
                ->whereNull('zugestellt_am')
                ->update(['zugestellt_am' => $jetzt]);

            if ($markiert === 1) {
                $ergebnis[] = new PostfachNachricht(
                    id: (int) $zeile->id,
                    projekt: (string) $zeile->projekt,
                    umgebung: (string) $zeile->umgebung,
                    quelle: (string) $zeile->quelle,
                    titel: (string) $zeile->titel,
                    text: (string) $zeile->text,
                    fingerabdruck: (string) $zeile->fingerabdruck,
                    erstellt: CarbonImmutable::parse((string) $zeile->created_at),
                );
            }
        }

        return $ergebnis;
    }

    private function verbindung(): ConnectionInterface
    {
        return $this->datenbanken->connection();
    }
}
