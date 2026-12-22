# Prüfung: versand-nach-antwort — 2026-12-22
Bereich `main..HEAD` (f3b0a6d), Branch `task/versand-nach-antwort-4620`. „Sonde“ = Wegwerf-Skript außerhalb des Repos. „L12/L13“ = eigener PHP-Prozess mit Laravel 12.77 und 13.49, `handleRequest()`, `fastcgi_finish_request` als Attrappe, die die Reihenfolge protokolliert.

| Kriterium / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| AK1 „die Antwort fertig, bevor der Kanal aufgerufen wird“ (5 Quellen) | bestanden | `test_ak1_*` grün; Sonde L12/L13 (Port, auch mit 404-Antwort): Ausgabe → finish → Versand. Echtes PHP-FPM nicht prüfbar (nicht installiert) |
| AK1 „danach genau einmal raus“ | bestanden | wie oben, je 1 Versand |
| AK2 Befehl „beim Rücksprung aus dem Aufruf verschickt“ | nicht bestanden | ohne Anfrage im Prozess grün; nach interner Anfrage im Befehl nicht (Fund 1) |
| AK2 Queue-Worker | nicht bestanden | `test_ak2_queue_worker_*` grün, aber derselbe Codeweg wie Fund 1 (Sonde im Konsolenprozess, nicht im Worker) |
| AK3 `exit` → „beim Ende des PHP-Prozesses verschickt“ | bestanden | `test_ak3_exit_*`; Sonde L12/L13 |
| AK3 „fataler Fehler“ | bestanden | `test_ak3_fataler_*`; Sonde L12/L13: Speicherlimit und Laufzeitlimit, beide Meldungen gehen raus |
| AK4 „Zeitpunkt … der des Vorfalls“, auch Nachversand | bestanden | `test_ak4_*` (Zeitzone Europe/Berlin) |
| AK4 „Adresse, Details, Wiederholungen und Freigabe-Link bleiben … gleich“ | bestanden | `test_ak4_nachversand_*`, Mail und Telegram identisch |
| AK5 „wird die Meldung abgelegt“ | teilweise | `test_ak5_*` grün; bei zugleich gestörtem Log verloren (Fund 5) |
| AK5 „die Sperre bleibt gesetzt“ | bestanden | `test_ak5_gescheiterte_*` |
| AK5 „die Antwort bleibt unverändert“ | bestanden | `test_ak5_gescheiterte_*` |
| AK6 „älteste zuerst“ | bestanden | `test_ak6_aelteste_*` |
| AK6 „jede genau einmal“ | teilweise | nacheinander und verschachtelt bestanden; echte Gleichzeitigkeit nicht geprüft (Sperre nur gelesen); nach Timeout mehrfach (Fund 3, Sonde) |
| AK6 „Scheitert eine, kommt sie zurück“, Exit 1, übrige erst nächstes Mal | bestanden | `test_ak6_scheitert_eine_*`; Folge siehe Fund 2 |
| AK6 Scheduler alle 5 Minuten, nur wenn etwas abgelegt ist | bestanden | `test_ak6_scheduler_*` |
| AK6 „nach jeder erfolgreich verschickten Meldung nachgeholt“ | bestanden | `test_ak6_naechste_*` |
| AK7 „Älter als 3 Tage → verfällt“ | bestanden | `test_ak7_nach_drei_tagen_*` |
| AK7 50 abgelegt → neue nicht, `warning` mit Fingerabdruck | bestanden | `test_ak7_die_einundfuenfzigste_*` |
| AK7 „Im Cache steht kein Klartext“ | bestanden | `test_ak7_im_cache_*` am Datei-Cache; offen steht nur der Zeitpunkt |
| AK8 Cache gestört → `warning`, kein Abbruch, Exit 1 | bestanden | `test_ak8_gestoerter_cache_*` |
| AK8 Unlesbares verworfen, `warning`, Exit 0 | bestanden | `test_ak8_unlesbare_*` prüft den Exit-Code des ersten Laufs nicht; im Code gelesen: `entnimm()` liefert danach null → 0 |
| AK9 keine neue Meldung während Versand oder Nachversand | bestanden | `test_ak9_*` (beide mit Gegenprobe) |
| AK10 abgeschaltet: nichts verschickt, bleibt liegen, Exit 0 | bestanden | `test_ak10_*` |
| grundgeruest AK15 „im selben Prozess ohne Queue“, Telegram ≤ 5 s | bestanden | Suite grün; Timeout-Code unverändert |
| grundgeruest AK16 Kanalfehler | bestanden | `test_ak5_ein_erfolgreicher_*`, Suite |
| grundgeruest AK17 Wiedereintritts-Schutz | bestanden | wie AK9 |
| Host AK13 IPv6 „mit den ersten 48 Bit, Rest null“ | bestanden | `test_ipv6_wird_auf_die_ersten_48_bit_gekuerzt`; IPv4 und Trennung je voller IP: ScannerRauschenTest grün |
| README „Bricht der PHP-Prozess mitten im Versand ab, ist diese eine Meldung verloren.“ | nicht bestanden | Fund 6 |
| README FPM/FrankenPHP/LiteSpeed, Laravel 12 und 13 | teilweise | Reihenfolge mit L12/L13 belegt, echte SAPIs nicht prüfbar |

## Sicherheit
- Ablage verschlüsselt, JSON statt PHP-Objekte. Log nennt nur Klasse der Ursache und Fingerabdruck, keine Personendaten gefunden.
- Keine neuen Routen oder Eingaben.
- Endlosschleife: keine gefunden. `array_shift` je Arbeit; `ausfuehren()` bricht beim ersten Fehler ab; Schreibfehler im Cache wirft.

## Regressionen
`vendor/bin/phpunit --no-progress`: 620 Tests, 4378 Assertions, grün (Laravel 13.49). Unter Laravel 12 nur die Sonde, nicht die Suite.

## Funde: 1 muss, 5 sollte, 4 kann
- **muss 1 — Konsole: Meldung hängt bis zum Prozessende (AK2)** — `src/Infrastructure/NachAntwort.php:44`. Ein gesetzter `AnfrageHalter` gilt auch in Befehl und Worker als Web-Anfrage. Sonde im Konsolenprozess: Meldung aus `Kernel::handle()` ohne `terminate()` erst am Prozessende; nach `Route::dispatch()` bleibt der Halter gesetzt (nur `RequestHandled` leert ihn, `src/AlertsServiceProvider.php:230`), auch spätere Meldungen ohne Bezug zur Anfrage warten. Bei SIGKILL (Job-Timeout im Worker) verloren. Einordnung: in `app/` und `module/` der Projekte unter `/home/joerg/projekte` per grep kein solcher Aufruf in der Konsole gefunden; heute also ohne bekannten Betroffenen.
- **sollte 2 — Eine dauerhaft scheiternde Meldung blockiert alle jüngeren** — `src/Application/VersendeNachversand.php:62`. Sie kommt als älteste immer wieder nach vorn. Sonde: 5 Läufe plus eine neue Meldung → zwei jüngere nie zugestellt, bis die erste nach 3 Tagen verfällt; kurz danach verfallen auch sie. Beispiel: falsche Adresse in `alerts.mail.to_je_quelle`. Entspricht AK6, widerspricht dem Ziel → Spec-Lücke.
- **sollte 3 — Mehrfachversand ohne Grenze** — `src/Application/VersendeNachversand.php:77-92`. Nimmt der Mailserver an, antwortet aber zu spät, gilt der Versand als gescheitert. Sonde: 20 Läufe → 21 Zustellungen; rechnerisch bis zu 864 in 3 Tagen. Kein Versuchszähler, kein wachsender Abstand. Der README-Rat zum knappen SMTP-`timeout` erhöht das Risiko.
- **sollte 4 — Abgelegtes verschwindet still, wenn kein Kanal eingerichtet ist** — `src/Infrastructure/NotificationVersand.php` (`sende()` kehrt bei leerer Empfängerliste normal zurück), `src/Application/VersendeNachversand.php:80`. Sonde: `alerts.channels` oder `alerts.mail.to` leer → Exit 0, Ablage leer, nichts zugestellt, keine Warnung.
- **sollte 5 — Log und Kanal zugleich gestört (z. B. Platte voll): Meldung verloren** — `src/Application/MeldeAlert.php:62` fängt nur `VersandGescheitert`; wirft der Logger in `sende()`, wird nicht abgelegt. Beim Nachversand wirft `VersendeNachversand.php:86` vor `legeAb()`: Die entnommene Meldung ist weg, der Befehl endet mit Exception. Beides per Sonde bestätigt.
- **sollte 6 — Abbruch beim Versand am Prozessende verliert alle übrigen** — `src/Infrastructure/NachAntwort.php:61-76`. Endet die Anfrage mit `exit` und bricht der erste Versand ebenfalls mit `exit` ab, gehen alle weiteren vorgemerkten Meldungen verloren (Sonde: 3 vorgemerkt, 0 verschickt). README sagt „diese eine Meldung“. Nach normalem Abschluss fängt das Netz die übrigen auf.
- kann 7 — Vorgemerktes wächst unbegrenzt: 20.000 gleiche Meldungen à 2 KB in einer Anfrage → 132 MB Spitze, 60.000 → Speicherlimit 128 MB überschritten (`NachAntwort.php:34`).
- kann 8 — `exit` ohne `*_finish_request` (`mod_php`): Vor dem Versand wird kein Ausgabepuffer geleert, der Besucher kann warten; README sagt „Inhalt gesendet“. Nur gelesen (`NachAntwort.php:69-76`).
- kann 9 — Veraltet: „Der Versand ist synchron“ in `README.md:236`, `src/Config/alerts.php:88` und `:112`.
- kann 10 — Nach einem Ausfall holt die erste erfolgreiche Meldung bis zu 50 Mails am Stück nach, auch in einem Job (Laufzeitlimit) oder FPM-Prozess (`MeldeAlert.php:70`). Nur gelesen.

## Neue Tasks: keine (laut Auftrag)
## Fazit: nicht freigegeben

## Behebung (Moderator, 2026-12-22)
muss 1 und sollte 2, 3, 5, 6 behoben, je mit Regressions-Test. sollte 4: bewusst so, Regel in der Spec. kann 8, 9: Doku korrigiert. kann 7, 10: bleiben.
