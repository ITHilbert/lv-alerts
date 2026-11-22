<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure\Notification;

use ITHilbert\Alerts\Infrastructure\Ntfy\NtfyKanal;

final class NtfyChannel
{
    public function __construct(private readonly NtfyKanal $ntfy) {}

    public function send(object $notifiable, AlertNotification $notification): void
    {
        $this->ntfy->sende($notification->betreff(), $notification->pushText(), $notification->freigabeLink());
    }
}
