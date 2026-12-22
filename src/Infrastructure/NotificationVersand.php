<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use ITHilbert\Alerts\Application\AlertVersand;
use ITHilbert\Alerts\Application\Protokoll;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Exceptions\VersandGescheitert;
use ITHilbert\Alerts\Infrastructure\Notification\AlertNotification;
use ITHilbert\Alerts\Infrastructure\Notification\DatenbankChannel;
use ITHilbert\Alerts\Infrastructure\Notification\NtfyChannel;
use ITHilbert\Alerts\Infrastructure\Notification\TelegramChannel;
use ITHilbert\Alerts\Infrastructure\Ntfy\NtfyKanal;

final class NotificationVersand implements AlertVersand
{
    public function __construct(
        private readonly Dispatcher $dispatcher,
        private readonly Repository $config,
        private readonly Protokoll $logger,
        private readonly NtfyKanal $ntfy,
    ) {}

    public function sende(Alert $alert): void
    {
        $empfaenger = $this->empfaenger($alert);
        $gescheitert = [];

        foreach ($empfaenger as $kanal => $notifiable) {
            try {
                $this->dispatcher->sendNow($notifiable, new AlertNotification($alert, $kanal));
            } catch (\Throwable $e) {
                $gescheitert[] = $kanal;
                $this->logger->warning(
                    'Alerts: Versand über Kanal "'.$kanal.'" fehlgeschlagen: '
                    .SichereFehlerbeschreibung::von($e, ...$this->geheimnisse()),
                );
            }
        }

        if ($gescheitert !== [] && count($gescheitert) === count($empfaenger)) {
            throw VersandGescheitert::ueber($gescheitert);
        }
    }

    /** @return array<string, AnonymousNotifiable> */
    private function empfaenger(Alert $alert): array
    {
        $kanaele = array_filter(array_map('trim', explode(',', strtolower((string) $this->config->get('alerts.channels', '')))));
        $erlaubt = $this->kanaeleDerQuelle($alert);

        if ($erlaubt !== null) {
            $kanaele = array_values(array_intersect($kanaele, $erlaubt));
        }

        $ergebnis = [];

        if (in_array(AlertNotification::KANAL_MAIL, $kanaele, true)) {
            $adressen = $this->adressen($this->mailEmpfaengerDerQuelle($alert));

            if ($adressen === []) {
                $adressen = $this->adressen($this->config->get('alerts.mail.to'));
            }

            if ($adressen !== []) {
                $ergebnis[AlertNotification::KANAL_MAIL] = (new AnonymousNotifiable)->route('mail', $adressen);
            }
        }

        $chatId = trim((string) $this->config->get('alerts.telegram.chat_id'));

        if (in_array(AlertNotification::KANAL_TELEGRAM, $kanaele, true)
            && $chatId !== '' && trim((string) $this->config->get('alerts.telegram.bot_token')) !== '') {
            $ergebnis[AlertNotification::KANAL_TELEGRAM] = (new AnonymousNotifiable)->route(TelegramChannel::class, $chatId);
        }

        if (in_array(AlertNotification::KANAL_NTFY, $kanaele, true) && $this->ntfy->eingerichtet()) {
            $ergebnis[AlertNotification::KANAL_NTFY] = (new AnonymousNotifiable)->route(NtfyChannel::class, true);
        }

        if (in_array(AlertNotification::KANAL_DATENBANK, $kanaele, true)) {
            $ergebnis[AlertNotification::KANAL_DATENBANK] = (new AnonymousNotifiable)->route(DatenbankChannel::class, true);
        }

        return $ergebnis;
    }

    /**
     * Werte, die nie ins Log dürfen: Bot-Token, ntfy-Token und ntfy-URL (samt Topic).
     *
     * @return list<string>
     */
    private function geheimnisse(): array
    {
        $ntfyUrl = rtrim(trim((string) $this->config->get('alerts.ntfy.url')), '/');
        $topic = trim((string) $this->config->get('alerts.ntfy.topic'));

        return array_values(array_filter([
            trim((string) $this->config->get('alerts.telegram.bot_token')),
            trim((string) $this->config->get('alerts.ntfy.token')),
            $ntfyUrl !== '' && $topic !== '' ? $ntfyUrl.'/'.$topic : '',
            $ntfyUrl,
        ], static fn (string $wert): bool => $wert !== ''));
    }

    private function mailEmpfaengerDerQuelle(Alert $alert): mixed
    {
        $alle = $this->config->get('alerts.mail.to_je_quelle');
        $quelle = $alert->vorfall->quelle->value;

        return is_array($alle) && array_key_exists($quelle, $alle) ? $alle[$quelle] : null;
    }

    /** @return list<string> */
    private function adressen(mixed $wert): array
    {
        return array_values(array_filter(array_map('trim', explode(',', is_scalar($wert) ? (string) $wert : ''))));
    }

    /**
     * Kanäle aus `alerts.kanaele.<quelle>`; null = nichts gesetzt (alle aktiven Kanäle).
     * Der Schlüssel wird über das Array gelesen, weil `404`/`403` in PHP Integer-Schlüssel sind.
     *
     * @return list<string>|null
     */
    private function kanaeleDerQuelle(Alert $alert): ?array
    {
        $alle = $this->config->get('alerts.kanaele');
        $quelle = $alert->vorfall->quelle->value;

        if (! is_array($alle) || ! array_key_exists($quelle, $alle) || ! is_array($alle[$quelle])) {
            return null;
        }

        $liste = $alle[$quelle];
        $bekannt = AlertNotification::bekannteKanaele();
        $ergebnis = [];

        foreach ($liste as $name) {
            $name = strtolower(trim(is_scalar($name) ? (string) $name : ''));

            if (in_array($name, $bekannt, true)) {
                $ergebnis[] = $name;
            } elseif ($name !== '') {
                $this->logger->warning('Alerts: Unbekannter Kanal "'.$name.'" in alerts.kanaele.'.$quelle.' wird ignoriert.');
            }
        }

        return $ergebnis;
    }
}
