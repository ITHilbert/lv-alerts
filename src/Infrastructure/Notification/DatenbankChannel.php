<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure\Notification;

use ITHilbert\Alerts\Infrastructure\Datenbank\DatenbankPostfach;

final class DatenbankChannel
{
    public function __construct(private readonly DatenbankPostfach $postfach) {}

    public function send(object $notifiable, AlertNotification $notification): void
    {
        $this->postfach->ablegen($notification->alert(), $notification->pushText());
    }
}
