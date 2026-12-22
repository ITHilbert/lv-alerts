# Versand nach der Antwort (#4620)
Stand: Review-Funde behoben, nächster Schritt Abschluss und Tag 3.1.0

## Gehört in ein Paket für alle?
Nutzer: 20 Apps (composer.lock). a) Alle betroffen, der Versand hält überall die Antwort auf. b) Inhalt, Kanäle, Sperre und Config bleiben; nur der Zeitpunkt des Versands ändert sich, dazu ein Scheduler-Eintrag, der ohne Abgelegtes nichts startet. c) Kein Schalter nötig, niemand braucht das Warten. Entscheidung: allgemein im Paket, Minor-Version.

## Ursache der 10 Sekunden
Der Zeitpunkt der Meldung entsteht direkt vor dem Versand (`MeldeAlert::baue`), der `Date`-Kopf in Symfony erst beim Schreiben nach SMTP-`DATA`. Mail ist der erste Kanal. Die 10 s liegen also im SMTP-Dialog vor `DATA` (Verbindung, STARTTLS, Anmeldung, MAIL FROM, RCPT TO). Welcher Schritt: nur auf dem Webserver messbar.

## Entwurf
- Port `Application\Aufschub::nachAntwort(\Closure $arbeit): void`; Adapter `Infrastructure\NachAntwort`: Web-Anfrage (`AnfrageHalter::anfrage() !== null` oder `! runningInConsole()`) → vormerken, abarbeiten über `app()->terminating()` (aktuelle App-Instanz, Octane) und als Netz `register_shutdown_function` (nur eine WeakReference halten, sonst bleiben Test-Apps im Speicher); sonst sofort.
- `MeldeAlert::ausfuehren` nimmt den Zeitpunkt sofort und verschiebt Drosselung, Aufbau, Versand; der Wiedereintritts-Schutz gilt in der verschobenen Arbeit.
- Port `Application\Nachversandablage` (ablegen, entnehmen, istLeer), Adapter `Infrastructure\CacheNachversandablage` nach Muster `CacheTagessammlung404` (Store, `CacheSperre`, `StringEncrypter`); gespeichert wird JSON verschlüsselt, keine PHP-Objekte.
- UseCase `Application\VersendeNachversand`, Befehl `alerts:nachversand`, Scheduler `everyFiveMinutes()->when(nicht leer)->withoutOverlapping()`.

Bestehende Tests: tests/Feature/DrosselungTest.php, DrosselErsatzTest.php, Http404DringendTest.php, HttpStatusErfassungTest.php, ExceptionErfassungTest.php, LogErfassungTest.php, PortTest.php, SammelmailVersandfehlerTest.php
- [x] T1 (AK1–AK10) [senior] — Tests: tests/Feature/VersandNachAntwortTest.php, tests/Feature/NachversandTest.php
- [x] T2 README, CHANGELOG
- [x] T3 (AK2, AK3, AK6, AK11) [senior] Funde 1, 2, 3, 5, 6 aus pruefung.md. Fund 4: bewusst so (Spec, Regeln). Funde 8, 9: Doku, Moderator. Funde 7, 10: bleiben.
