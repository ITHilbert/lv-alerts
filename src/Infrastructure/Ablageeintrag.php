<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\StringEncrypter;
use ITHilbert\Alerts\Application\Nachversandablage;
use ITHilbert\Alerts\Domain\AbgelegteMeldung;

/**
 * Eine Meldung in der Nachversandablage, wie sie im Cache steht: offen nur Zahlen, die Meldung selbst verschlüsselt.
 * Zeiten in Mikrosekunden seit 1970, Fälligkeit 0 = sofort.
 */
final readonly class Ablageeintrag
{
    private const MIKRO = 1_000_000;

    private const FRIST_SEKUNDEN = Nachversandablage::AUFBEWAHRUNG_TAGE * 86400;

    private function __construct(
        public int $zeit,
        private int $faellig,
        private int $fehlschlaege,
        private string $daten,
    ) {}

    public static function verschluesselt(AbgelegteMeldung $meldung, StringEncrypter $encrypter): self
    {
        return new self(
            self::mikrosekunden($meldung->alert->zeitpunkt),
            $meldung->faelligAb === null ? 0 : self::mikrosekunden($meldung->faelligAb),
            $meldung->fehlschlaege,
            $encrypter->encryptString(AlertJson::aus($meldung->alert)),
        );
    }

    public static function ausRoh(mixed $roh): ?self
    {
        if (! is_array($roh) || ! is_int($roh['zeit'] ?? null) || ! is_int($roh['faellig'] ?? null)
            || ! is_int($roh['fehlschlaege'] ?? null) || ! is_string($roh['daten'] ?? null)) {
            return null;
        }

        return new self($roh['zeit'], $roh['faellig'], $roh['fehlschlaege'], $roh['daten']);
    }

    /** @return array{zeit: int, faellig: int, fehlschlaege: int, daten: string} */
    public function roh(): array
    {
        return ['zeit' => $this->zeit, 'faellig' => $this->faellig, 'fehlschlaege' => $this->fehlschlaege, 'daten' => $this->daten];
    }

    /** null, wenn nicht lesbar, z. B. nach Wechsel des APP_KEY. */
    public function meldung(StringEncrypter $encrypter): ?AbgelegteMeldung
    {
        try {
            return new AbgelegteMeldung(AlertJson::lies($encrypter->decryptString($this->daten)), $this->fehlschlaege);
        } catch (\Throwable) {
            return null; // der Aufrufer zählt und protokolliert
        }
    }

    public function istFaellig(): bool
    {
        return $this->faellig <= self::mikrosekunden(CarbonImmutable::now());
    }

    /** Sekunden bis zum Verfall, gezählt ab dem Vorfall; 0 oder weniger = verfallen. */
    public function restSekunden(): int
    {
        $rest = $this->zeit + self::FRIST_SEKUNDEN * self::MIKRO - self::mikrosekunden(CarbonImmutable::now());

        return (int) ceil($rest / self::MIKRO);
    }

    private static function mikrosekunden(CarbonImmutable $zeitpunkt): int
    {
        return (int) $zeitpunkt->format('Uu');
    }
}
