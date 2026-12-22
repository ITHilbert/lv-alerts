<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Console;

use Illuminate\Console\Command;
use ITHilbert\Alerts\Application\VersendeNachversand;

final class NachversandCommand extends Command
{
    public const NAME = 'alerts:nachversand';

    protected $signature = self::NAME;

    protected $description = 'Verschickt Meldungen, deren Versand zuvor auf allen Kanälen gescheitert ist';

    public function handle(VersendeNachversand $versendeNachversand): int
    {
        if (! $versendeNachversand->ausfuehren()) {
            $this->error('Nachversand abgebrochen, die Ursache steht im Log.');

            return self::FAILURE;
        }

        $this->info('Nachversand abgeschlossen.');

        return self::SUCCESS;
    }
}
