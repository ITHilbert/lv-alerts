<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use ITHilbert\Alerts\Tests\TestCase;
use ITHilbert\Alerts\Tests\VersandHilfen;
use Symfony\Component\Mime\Email;

/** versand-nach-antwort AK6 (#4620): Nach jedem gescheiterten Nachversand wartet die Meldung länger. */
final class NachversandWartezeitTest extends TestCase
{
    use VersandHilfen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kanalEinrichten();
    }

    /** Dauerhaft unzustellbar, z. B. falsche Adresse; alle anderen Meldungen kommen an. */
    private function unzustellbar(string $schluessel): void
    {
        $this->kanalStoeren(static fn (Email $mail): bool => str_ends_with((string) $mail->getSubject(), 'Titel '.$schluessel));
    }

    private function schedulerStartet(): bool
    {
        foreach ($this->app->make(Schedule::class)->events() as $eintrag) {
            if ($eintrag instanceof Event && str_contains((string) $eintrag->command, 'alerts:nachversand')) {
                return $eintrag->filtersPass($this->app);
            }
        }

        $this->fail('alerts:nachversand fehlt im Scheduler.');
    }

    // AK6: Wartezeit zählt ab dem gescheiterten Nachversand; der Scheduler startet vorher nichts
    public function test_ak6_wartezeit_verdoppelt_sich_bis_hoechstens_sechs_stunden(): void
    {
        $this->scheitern('a');
        $this->travel(1)->hours();
        $this->kanalStoeren();

        $this->assertTrue($this->schedulerStartet(), 'Der erste Nachversand ist sofort fällig.');
        $this->assertSame(1, $this->nachversand());
        $versuche = 2;
        $this->assertCount($versuche, $this->kanal->versuche);

        foreach ([10, 20, 40, 80, 160, 320, 360, 360] as $minuten) {
            $this->travel($minuten * 60 - 1)->seconds();
            $this->assertFalse($this->schedulerStartet(), "Vor Ablauf von {$minuten} Minuten ist nichts fällig.");
            $this->assertSame(0, $this->nachversand());
            $this->assertCount($versuche, $this->kanal->versuche, "Vor Ablauf von {$minuten} Minuten versucht.");

            $this->travel(2)->seconds();
            $this->assertTrue($this->schedulerStartet(), "Nach {$minuten} Minuten ist die Meldung fällig.");
            $this->assertSame(1, $this->nachversand());
            $this->assertCount(++$versuche, $this->kanal->versuche, "Nach {$minuten} Minuten nicht versucht.");
        }
    }

    // AK6
    public function test_ak6_wartende_meldung_haelt_juengere_nicht_auf(): void
    {
        $this->scheitern('alt');
        $this->travel(1)->minutes();
        $this->scheitern('jung');
        $this->unzustellbar('alt');

        $this->assertSame(1, $this->nachversand());
        $this->assertSame([], $this->zugestellt());

        $this->assertTrue($this->schedulerStartet(), 'Die jüngere Meldung ist fällig.');
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['jung'], $this->zugestellt());

        // Die Wartezeit der älteren übersteht das Entnehmen der jüngeren.
        $this->assertFalse($this->schedulerStartet());
        $this->kanalReparieren();
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['jung'], $this->zugestellt());

        $this->travel(11)->minutes();
        $this->assertSame(0, $this->nachversand());
        $this->assertSame(['jung', 'alt'], $this->zugestellt());
    }

    // AK6: auch das Nachholen nach einer erfolgreichen Meldung zählt als Nachversand und beachtet die Wartezeit
    public function test_ak6_nachholen_nach_erfolg_beachtet_die_wartezeit(): void
    {
        $this->scheitern('alt');
        $this->unzustellbar('alt');
        $this->melde('neu-1');
        $this->assertCount(3, $this->kanal->versuche, 'Der erste Nachversand von „alt“ ist sofort fällig.');

        $this->kanalReparieren();
        $this->melde('neu-2');
        $this->assertSame(['neu-1', 'neu-2'], $this->zugestellt());

        $this->travel(11)->minutes();
        $this->melde('neu-3');
        $this->assertSame(['neu-1', 'neu-2', 'neu-3', 'alt'], $this->zugestellt());
    }
}
