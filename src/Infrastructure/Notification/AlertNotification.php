<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure\Notification;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use ITHilbert\Alerts\Application\Schalter;
use ITHilbert\Alerts\Domain\Alert;

/** Bewusst kein ShouldQueue: der Versand muss auch bei ausgefallener Queue funktionieren. */
final class AlertNotification extends Notification
{
    public const KANAL_MAIL = 'mail';

    public const KANAL_TELEGRAM = 'telegram';

    public const KANAL_NTFY = 'ntfy';

    public const KANAL_DATENBANK = 'datenbank';

    public const DRINGEND = '[DRINGEND] ';

    /** Kanalname → Notification-Kanal von Laravel. */
    private const KANAELE = [
        self::KANAL_MAIL => 'mail',
        self::KANAL_TELEGRAM => TelegramChannel::class,
        self::KANAL_NTFY => NtfyChannel::class,
        self::KANAL_DATENBANK => DatenbankChannel::class,
    ];

    public function __construct(
        private readonly Alert $alert,
        private readonly string $kanal,
    ) {}

    /** @return list<string> */
    public static function bekannteKanaele(): array
    {
        return array_keys(self::KANAELE);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return [self::KANAELE[$this->kanal] ?? TelegramChannel::class];
    }

    public function alert(): Alert
    {
        return $this->alert;
    }

    public function betreff(): string
    {
        return $this->kennzeichen().'['.$this->alert->projekt.'] '.$this->alert->vorfall->titel;
    }

    /** „[DRINGEND] “ bei dringenden Meldungen, sonst leer – für Betreff, Telegram, ntfy und Postfach. */
    public function kennzeichen(): string
    {
        return $this->alert->vorfall->dringend ? self::DRINGEND : '';
    }

    public function freigabeLink(): string
    {
        return $this->alert->freigabeLink;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nachricht = (new MailMessage)
            ->subject($this->betreff())
            ->view($this->alert->sammelbericht !== null ? 'alerts::mail.sammelmeldung' : 'alerts::mail.alert', $this->daten());

        $mailer = config('alerts.mail.mailer');

        return is_string($mailer) && $mailer !== '' ? $nachricht->mailer($mailer) : $nachricht;
    }

    public function telegramText(): string
    {
        return trim(view('alerts::telegram.alert', $this->daten())->render());
    }

    /** Text für ntfy und Postfach: ohne URL der Anfrage und ohne Details (Personenbezug). */
    public function pushText(): string
    {
        return trim(view('alerts::push.alert', $this->daten())->render());
    }

    /** @return array{alert: Alert, kennzeichen: string, mitFehlertext: bool} */
    private function daten(): array
    {
        return [
            'alert' => $this->alert,
            'kennzeichen' => $this->kennzeichen(),
            'mitFehlertext' => Schalter::an(app('config'), 'alerts.'.$this->kanal.'.fehlertext', $this->kanal === self::KANAL_MAIL),
        ];
    }
}
