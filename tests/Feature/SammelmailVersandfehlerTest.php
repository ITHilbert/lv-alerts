<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Filesystem\Filesystem;
use ITHilbert\Alerts\Application\AlertVersand;
use ITHilbert\Alerts\Application\Tagessammlung404;
use ITHilbert\Alerts\Domain\Alert;
use ITHilbert\Alerts\Domain\Aufruf404;
use ITHilbert\Alerts\Domain\Tagesstand404;
use ITHilbert\Alerts\Infrastructure\NotificationVersand;
use ITHilbert\Alerts\Tests\SammelmailHilfen;
use ITHilbert\Alerts\Tests\TestCase;

/** 404-sammelmail AK22, AK23 (#4498): gescheiterter Versand behält die Tagessammlung, der nächste Lauf holt sie nach. */
final class SammelmailVersandfehlerTest extends TestCase
{
    use SammelmailHilfen;

    private ?string $cachePfad = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['alerts.channels' => 'mail']); // die Basis aktiviert auch Telegram, das hier zustellen würde
    }

    protected function tearDown(): void
    {
        if ($this->cachePfad !== null) {
            (new Filesystem)->deleteDirectory($this->cachePfad);
        }

        parent::tearDown();
    }

    private function mailer(string $name): void
    {
        config(['alerts.mail.mailer' => $name]);
    }

    private function stand(string $datum = '2026-10-20'): Tagesstand404
    {
        return $this->app->make(Tagessammlung404::class)->lies(CarbonImmutable::parse($datum)->startOfDay());
    }

    private function um7(string $datum): void
    {
        $this->travelTo(CarbonImmutable::parse($datum.' 07:00:00'));
    }

    // AK22: alle Kanäle gescheitert → Exit 1, kein „Verschickt“, Sammlung vollständig erhalten
    public function test_gescheiterter_versand_endet_mit_fehler_und_behaelt_die_sammlung(): void
    {
        $this->toterLink('/tot');
        $this->toterLink('/tot', '198.51.100.7', 'Zweitbrowser');
        $this->nichtGefunden('/fremd');
        $vorher = $this->stand();
        $this->mailer('kaputt');

        $this->assertSame(1, $this->sammelBefehl($this->sammelDatum));
        $this->assertStringNotContainsString('Verschickt', $this->befehlAusgabe());
        $this->assertStringContainsString('nicht verschickt', $this->befehlAusgabe());
        $this->assertCount(2, $vorher->pfade);
        $this->assertEquals($vorher, $this->stand());
    }

    // AK22: der Fall aus der Meldung – MAIL_FROM_ADDRESS fehlt
    public function test_fehlender_absender_endet_mit_fehler_und_behaelt_die_sammlung(): void
    {
        $this->toterLink('/tot');
        config(['mail.from.address' => null]);
        $this->app['mail.manager']->forgetMailers();

        $this->assertSame(1, $this->sammelBefehl($this->sammelDatum));
        $this->assertCount(1, $this->stand()->pfade);
    }

    // AK22: der nächste tägliche Lauf holt nach, je Tag eine eigene Mail
    public function test_naechster_lauf_holt_den_gescheiterten_tag_nach(): void
    {
        $this->toterLink('/erster-tag');
        $this->mailer('kaputt');
        $this->um7('2026-10-21');
        $this->assertSame(1, $this->sammelBefehl());

        $this->toterLink('/zweiter-tag');
        $this->mailer('array');
        $this->um7('2026-10-22');
        $this->assertSame(0, $this->sammelBefehl());

        $mails = $this->sammelmails();
        $this->assertCount(2, $mails);
        $this->assertStringContainsString('/erster-tag', $this->mailText($mails[0]));
        $this->assertStringNotContainsString('/zweiter-tag', $this->mailText($mails[0]));
        $this->assertStringContainsString('/zweiter-tag', $this->mailText($mails[1]));

        $this->assertSame(0, $this->sammelBefehl());
        $this->assertCount(2, $this->sammelmails(), 'Nach dem Nachholen sind beide Sammlungen geleert.');
    }

    // AK22: ein gescheiterter Tag hält die übrigen nicht auf
    public function test_ein_gescheiterter_tag_haelt_die_uebrigen_nicht_auf(): void
    {
        $this->toterLink('/erster-tag');
        $this->travelTo(CarbonImmutable::parse('2026-10-21 12:00:00'));
        $this->toterLink('/zweiter-tag');
        $this->um7('2026-10-22');

        $echt = $this->app->make(NotificationVersand::class);
        $this->app->instance(AlertVersand::class, new class($echt) implements AlertVersand
        {
            private bool $erster = true;

            public function __construct(private readonly AlertVersand $echt) {}

            public function sende(Alert $alert): void
            {
                config(['alerts.mail.mailer' => $this->erster ? 'kaputt' : 'array']);
                $this->erster = false;
                $this->echt->sende($alert);
            }
        });

        $this->assertSame(1, $this->sammelBefehl());
        $this->assertStringContainsString('/zweiter-tag', $this->mailText($this->sammelmail()));
        $this->assertCount(1, $this->stand('2026-10-20')->pfade);
        $this->assertTrue($this->stand('2026-10-21')->istLeer());
    }

    // AK22: 404 während des gescheiterten Versands werden mit der zurückgelegten Sammlung zusammengeführt
    public function test_404_waehrend_des_gescheiterten_versands_werden_zusammengefuehrt(): void
    {
        $this->toterLink('/tot');
        $this->mailer('kaputt');

        $echt = $this->app->make(NotificationVersand::class);
        $sammlung = $this->app->make(Tagessammlung404::class);
        $this->app->instance(AlertVersand::class, new class($echt, $sammlung) implements AlertVersand
        {
            public function __construct(private readonly AlertVersand $echt, private readonly Tagessammlung404 $sammlung) {}

            public function sende(Alert $alert): void
            {
                $tag = CarbonImmutable::parse('2026-10-20')->startOfDay();
                $this->sammlung->merke($tag, new Aufruf404('/tot', null, false, '198.51.100.7 · Neu'));
                $this->sammlung->merke($tag, new Aufruf404('/neu', null, false, '198.51.100.7 · Neu'));
                $this->echt->sende($alert);
            }
        });

        $this->assertSame(1, $this->sammelBefehl($this->sammelDatum));

        $pfade = [];
        foreach ($this->stand()->pfade as $pfad) {
            $pfade[$pfad->pfad] = $pfad;
        }
        $this->assertCount(2, $pfade);
        $this->assertSame(2, $pfade['/tot']->aufrufe);
        $this->assertTrue($pfade['/tot']->eigenerToterLink);
        $this->assertCount(2, $pfade['/tot']->quellen);
        $this->assertSame(1, $pfade['/neu']->aufrufe);
    }

    // AK22: ein erfolgreicher Kanal genügt
    public function test_ein_erfolgreicher_kanal_gilt_als_verschickt(): void
    {
        config([
            'alerts.channels' => 'mail,telegram',
            'alerts.telegram.bot_token' => '123:abc',
            'alerts.telegram.chat_id' => '42',
        ]);
        $this->toterLink('/tot');
        $this->mailer('kaputt');

        $this->sammelmailVersenden();

        $this->assertStringContainsString('Verschickt', $this->befehlAusgabe());
        $this->assertCount(1, $this->telegramAnfragen());
        $this->assertTrue($this->stand()->istLeer());
    }

    // AK23: Zurücklegen verlängert die Frist nicht, der tägliche Lauf löscht Abgelaufenes auch im File-Store
    public function test_frist_bleibt_und_abgelaufenes_verschwindet_aus_dem_file_store(): void
    {
        $this->cachePfad = sys_get_temp_dir().'/alerts-frist-'.bin2hex(random_bytes(6));
        config([
            'cache.stores.frist' => ['driver' => 'file', 'path' => $this->cachePfad],
            'alerts.drosselung.store' => 'frist',
        ]);
        $this->toterLink('/tot');
        $this->mailer('kaputt');

        foreach (['2026-10-21', '2026-10-22', '2026-10-23'] as $datum) {
            $this->um7($datum);
            $this->assertSame(1, $this->sammelBefehl(), $datum);
        }

        $this->travelTo(CarbonImmutable::parse('2026-10-23 23:59:00'));
        $this->assertCount(1, $this->stand()->pfade);
        $this->assertCount(1, $this->sammlungsDateien());

        $this->um7('2026-10-24');
        $this->assertSame(0, $this->sammelBefehl());
        $this->assertSame([], $this->sammlungsDateien());
        $this->assertSame([], $this->sammelmails());
    }

    /** @return list<string> Cache-Dateien mit einer Tagessammlung */
    private function sammlungsDateien(): array
    {
        $treffer = [];
        foreach ((new Filesystem)->allFiles((string) $this->cachePfad) as $datei) {
            if (str_contains($datei->getContents(), 'ohne_pfad')) {
                $treffer[] = $datei->getPathname();
            }
        }

        return $treffer;
    }
}
