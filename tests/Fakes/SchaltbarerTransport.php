<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Fakes;

use Closure;
use Illuminate\Mail\Transport\ArrayTransport;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** Merkt sich jeden Versuch; `beimVersand` läuft während des Versands und lässt ihn scheitern, wenn es wirft. */
final class SchaltbarerTransport extends ArrayTransport
{
    /** @var list<Email> auch gescheiterte Versuche */
    public array $versuche = [];

    /** @var (Closure(Email): void)|null */
    public ?Closure $beimVersand = null;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        assert($message instanceof Email);
        $this->versuche[] = $message;

        if ($this->beimVersand !== null) {
            ($this->beimVersand)($message);
        }

        return parent::send($message, $envelope);
    }
}
