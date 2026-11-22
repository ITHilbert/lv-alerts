<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Infrastructure\Ntfy;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\HttpClientException;
use ITHilbert\Alerts\Exceptions\NtfyVersandFehlgeschlagen;

/**
 * Adapter zu einem ntfy-Server (Publish per HTTP-POST auf `<url>/<topic>`).
 * Übersetzt alle Fremd-Exceptions, damit weder Token noch URL samt Topic nach oben gelangen.
 */
final class NtfyKanal
{
    public function __construct(
        private readonly Factory $http,
        private readonly Repository $config,
    ) {}

    /** Eingerichtet = URL und Topic gesetzt; sonst wird der Kanal still übersprungen. */
    public function eingerichtet(): bool
    {
        return $this->basisUrl() !== '' && $this->topic() !== '';
    }

    /** @throws NtfyVersandFehlgeschlagen */
    public function sende(string $titel, string $text, string $klickLink): void
    {
        $kopfzeilen = array_filter([
            'Title' => $this->kopfzeile($titel),
            'Priority' => $this->kopfzeile((string) $this->config->get('alerts.ntfy.prioritaet', 'default')),
            'Tags' => $this->kopfzeile((string) $this->config->get('alerts.ntfy.tags', 'warning')),
            'Click' => $this->kopfzeile($klickLink),
        ], static fn (string $wert): bool => $wert !== '');

        $anfrage = $this->http
            ->timeout((int) $this->config->get('alerts.ntfy.timeout', 5))
            ->connectTimeout((int) $this->config->get('alerts.ntfy.connect_timeout', 3))
            ->withHeaders($kopfzeilen)
            ->withBody($text, 'text/plain; charset=utf-8');

        $token = trim((string) $this->config->get('alerts.ntfy.token'));

        if ($token !== '') {
            $anfrage = $anfrage->withToken($token);
        }

        try {
            $antwort = $anfrage->post($this->basisUrl().'/'.rawurlencode($this->topic()));
        } catch (HttpClientException|GuzzleException $e) {
            throw NtfyVersandFehlgeschlagen::verbindung($e::class);
        }

        if ($antwort->failed()) {
            throw NtfyVersandFehlgeschlagen::status($antwort->status());
        }
    }

    private function basisUrl(): string
    {
        return rtrim(trim((string) $this->config->get('alerts.ntfy.url')), '/');
    }

    private function topic(): string
    {
        return trim(trim((string) $this->config->get('alerts.ntfy.topic')), '/');
    }

    /**
     * Kopfzeilen dürfen keine Zeilenumbrüche enthalten. Nicht-ASCII wird nach RFC 2047 kodiert,
     * das ntfy beim Empfang dekodiert.
     */
    private function kopfzeile(string $wert): string
    {
        $wert = trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', $wert));

        return preg_match('/[^\x20-\x7E]/', $wert) === 1
            ? '=?UTF-8?B?'.base64_encode($wert).'?='
            : $wert;
    }
}
