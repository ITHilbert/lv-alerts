<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/**
 * Hilfen für die tägliche 404-Sammelmail (404-sammelmail, #4450).
 *
 * Annahmen über die Darstellung (aus der Spec bzw. den Gestaltungsvorgaben):
 *  - Betreff enthält „404-Sammelmeldung“ (AK9).
 *  - Abschnitte „Eigene tote Links“ (zuerst) und „Weitere 404“ (AK3).
 *  - Ein Pfad steht als Pfad (beginnt mit `/`) im Text, nicht nur als volle URL (AK2).
 *
 * Nur in Klassen, die von {@see TestCase} erben.
 */
trait SammelmailHilfen
{
    protected string $sammelDatum = '2026-10-20';

    /** 404-Anfrage gegen eine nicht vorhandene Route (absolute URL, damit `mailto:`/`tel:` als Pfad gelten). */
    protected function nichtGefunden(string $pfad, ?string $referer = null, string $ip = '203.0.113.57', string $ua = 'Testbrowser'): void
    {
        $headers = $referer === null ? [] : ['Referer' => $referer];

        $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $ua])
            ->get(rtrim((string) config('app.url'), '/').$pfad, $headers)
            ->assertNotFound();
    }

    /** 404 mit Referer der eigenen Seite (eigener toter Link). */
    protected function toterLink(string $pfad, string $ip = '203.0.113.57', string $ua = 'Testbrowser'): void
    {
        $this->nichtGefunden($pfad, 'http://localhost/start', $ip, $ua);
    }

    private string $letzteBefehlAusgabe = '';

    /** Ruft den Befehl auf; gibt den Exit-Code zurück, Ausgabe über {@see befehlAusgabe()}. */
    protected function sammelBefehl(?string $datum = null): int
    {
        $parameter = $datum === null ? [] : ['--datum' => $datum];

        $code = Artisan::call('alerts:404-sammelmail', $parameter);
        // Artisan::output() leert den Puffer beim Lesen; einmal merken, damit mehrere Abfragen dasselbe sehen.
        $this->letzteBefehlAusgabe = Artisan::output();

        return $code;
    }

    protected function befehlAusgabe(): string
    {
        return $this->letzteBefehlAusgabe;
    }

    /** Versendet die Sammelmail des Testtags; der Befehl muss erfolgreich enden. */
    protected function sammelmailVersenden(?string $datum = null): void
    {
        $code = $this->sammelBefehl($datum ?? $this->sammelDatum);
        $this->assertSame(0, $code, 'alerts:404-sammelmail endet nicht mit 0: '.$this->befehlAusgabe());
    }

    /** @return list<SentMessage> */
    protected function sammelmails(string $mailer = 'array'): array
    {
        return array_values(array_filter(
            $this->mails($mailer),
            fn (SentMessage $mail): bool => str_contains($this->betreff($mail), '404-Sammelmeldung'),
        ));
    }

    protected function sammelmail(): SentMessage
    {
        $mails = $this->sammelmails();
        $this->assertCount(1, $mails, 'Erwartet: genau eine 404-Sammelmail.');

        return $mails[0];
    }

    /** Lesbarer Text des Mail-Inhalts (HTML, sonst Text-Teil), ohne Betreff – jeder Pfad soll genau einmal vorkommen. */
    protected function sammelText(?SentMessage $mail = null): string
    {
        $original = ($mail ?? $this->sammelmail())->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $original);
        $roh = (string) ($original->getHtmlBody() ?? $original->getTextBody());

        return $this->lesbar($roh);
    }

    protected function sammelHtml(?SentMessage $mail = null): string
    {
        $original = ($mail ?? $this->sammelmail())->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $original);

        return (string) ($original->getHtmlBody() ?? $original->getTextBody());
    }

    /** Abschnitt „Eigene tote Links“ bis zur Überschrift „Weitere 404“. */
    protected function abschnittEigene(?string $text = null): string
    {
        $text ??= $this->sammelText();
        $start = mb_strpos($text, 'Eigene tote Links');
        $this->assertNotFalse($start, 'Abschnitt „Eigene tote Links“ fehlt.');
        $ende = mb_strpos($text, 'Weitere 404', $start);
        $this->assertNotFalse($ende, 'Abschnitt „Weitere 404“ fehlt nach „Eigene tote Links“.');

        return mb_substr($text, $start, $ende - $start);
    }

    /** Abschnitt „Weitere 404“ bis zum Ende der Mail. */
    protected function abschnittWeitere(?string $text = null): string
    {
        $text ??= $this->sammelText();
        $start = mb_strpos($text, 'Eigene tote Links');
        $this->assertNotFalse($start, 'Abschnitt „Eigene tote Links“ fehlt.');
        $weitere = mb_strpos($text, 'Weitere 404', $start);
        $this->assertNotFalse($weitere, 'Abschnitt „Weitere 404“ fehlt nach „Eigene tote Links“.');

        return mb_substr($text, $weitere);
    }

    private function pfadMuster(string $pfad): string
    {
        // Pfad als eigenes Wort: nicht Teil einer URL (davor kein Host) und nicht Präfix eines längeren Pfads.
        return '~(?<![\w.%/:-])'.preg_quote($pfad, '~').'(?![\w.%/-])~u';
    }

    protected function vorkommen(string $text, string $pfad): int
    {
        return (int) preg_match_all($this->pfadMuster($pfad), $text);
    }

    protected function position(string $text, string $pfad): int
    {
        $this->assertSame(1, preg_match($this->pfadMuster($pfad), $text, $treffer, PREG_OFFSET_CAPTURE), "Pfad {$pfad} fehlt.");

        return $treffer[0][1];
    }

    protected function assertPfadEinmal(string $text, string $pfad, string $wo = 'in der Sammelmail'): void
    {
        $this->assertSame(1, $this->vorkommen($text, $pfad), "Pfad {$pfad} soll genau einmal {$wo} stehen.");
    }

    protected function assertPfadFehlt(string $text, string $pfad, string $wo = 'in der Sammelmail'): void
    {
        $this->assertSame(0, $this->vorkommen($text, $pfad), "Pfad {$pfad} darf nicht {$wo} stehen.");
    }
}
