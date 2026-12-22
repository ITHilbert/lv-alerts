<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use ITHilbert\Alerts\Application\VersendeSammelmail404;
use ITHilbert\Alerts\Exceptions\TagessammlungNichtVerfuegbar;
use ITHilbert\Alerts\Exceptions\VersandGescheitert;
use Psr\Log\LoggerInterface;

final class Sammelmail404Command extends Command
{
    public const NAME = 'alerts:404-sammelmail';

    protected $signature = self::NAME.' {--datum= : Tag als JJJJ-MM-TT, Standard: Vortag samt noch nicht verschickter Tage}';

    protected $description = 'Verschickt die tägliche Sammelmail aller 404 eines Tages';

    public function handle(VersendeSammelmail404 $versendeSammelmail, LoggerInterface $logger): int
    {
        $tag = $this->tag();

        if ($tag === null) {
            $this->error('Ungültiges Datum, erwartet JJJJ-MM-TT.');

            return self::FAILURE;
        }

        if ($this->mitDatum()) {
            return $this->versende($versendeSammelmail, $logger, $tag) ? self::SUCCESS : self::FAILURE;
        }

        $erfolg = true;

        foreach ($versendeSammelmail->tageBis($tag) as $einTag) {
            $erfolg = $this->versende($versendeSammelmail, $logger, $einTag, meldeLeer: $einTag->equalTo($tag)) && $erfolg;
        }

        return $erfolg ? self::SUCCESS : self::FAILURE;
    }

    private function versende(VersendeSammelmail404 $versendeSammelmail, LoggerInterface $logger, CarbonImmutable $tag, bool $meldeLeer = true): bool
    {
        $datum = $tag->format('d.m.Y');

        try {
            $bericht = $versendeSammelmail->ausfuehren($tag);
        } catch (TagessammlungNichtVerfuegbar $e) {
            $logger->warning('Alerts: 404-Sammelmail nicht verschickt – '.$e->getMessage());
            $this->error('404-Sammelmail nicht verschickt: '.$e->getMessage());

            return false;
        } catch (VersandGescheitert $e) {
            $this->error('404-Sammelmail für '.$datum.' nicht verschickt, die Sammlung bleibt erhalten: '.$e->getMessage());

            return false;
        }

        if ($bericht !== null) {
            $this->info('Verschickt: '.$bericht->titel());
        } elseif ($meldeLeer) {
            $this->info('Keine 404 für '.$datum.'.');
        }

        return true;
    }

    private function mitDatum(): bool
    {
        return ! in_array($this->option('datum'), [null, ''], true);
    }

    private function tag(): ?CarbonImmutable
    {
        $zone = config('app.timezone');
        $zone = is_string($zone) && $zone !== '' ? $zone : null;
        $datum = $this->option('datum');

        if (! $this->mitDatum()) {
            return CarbonImmutable::now($zone)->subDay()->startOfDay();
        }

        if (! is_string($datum) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $teile) !== 1
            || ! checkdate((int) $teile[2], (int) $teile[3], (int) $teile[1])) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $datum, $zone) ?: null;
    }
}
