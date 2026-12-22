<?php

declare(strict_types=1);

/*
 * Eigener PHP-Prozess (VersandNachAntwortTest, AK1 und AK3): bootet eine App und bearbeitet eine Web-Anfrage.
 * Aufruf: APP_RUNNING_IN_CONSOLE=false php web-anfrage.php <exit|fatal|middleware> <protokolldatei>
 * Das Protokoll hält die Reihenfolge fest: „anfrage-ende“ bzw. „antwort-fertig“ und je Mail „versand:<Betreff>“.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use ITHilbert\Alerts\AlertsServiceProvider;
use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;
use Orchestra\Testbench\Foundation\Application;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

require __DIR__.'/../../vendor/autoload.php';

[, $modus, $datei] = $argv;

$protokoll = static function (string $zeile) use ($datei): void {
    file_put_contents($datei, $zeile."\n", FILE_APPEND);
};

$app = Application::create();
$app['config']->set([
    'app.name' => 'Testprojekt',
    'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
    'cache.default' => 'array',
    'session.driver' => 'array',
    'logging.default' => 'null',
    'mail.default' => 'datei',
    'mail.from' => ['address' => 'app@example.com', 'name' => 'App'],
    'mail.mailers.datei' => ['transport' => 'datei'],
    'alerts.channels' => 'mail',
    'alerts.mail.to' => 'dev@example.com',
]);
$app->register(AlertsServiceProvider::class);

$app['mail.manager']->extend('datei', static fn (): ArrayTransport => new class($protokoll) extends ArrayTransport
{
    public function __construct(private readonly Closure $protokoll)
    {
        parent::__construct();
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        ($this->protokoll)('versand:'.($message instanceof Email ? $message->getSubject() : ''));

        return parent::send($message, $envelope);
    }
});

$app['router']->get('/abbruch', static function () use ($app, $modus, $protokoll): never {
    $app->make(AlertReporter::class)->melde(new Meldung(schluessel: 'vor.abbruch', titel: 'Vor dem Abbruch'));
    $protokoll('anfrage-ende');

    if ($modus === 'fatal') {
        eval('class DoppeltDeklariert {} class DoppeltDeklariert {}'); // Compile-Fehler: nicht fangbar
    }

    exit(0);
});

$kernel = $app->make(Kernel::class);

if ($modus === 'middleware') {
    $app->bind('middleware.wirft', static fn (): object => new class
    {
        public function handle(Request $request, Closure $next): never
        {
            throw new RuntimeException('Vor dem Routing');
        }
    });
    $kernel->prependMiddleware('middleware.wirft');
}

$request = Request::create('http://localhost/abbruch');
$response = $kernel->handle($request);
$protokoll('antwort-fertig:'.$response->getStatusCode());
$kernel->terminate($request, $response);
