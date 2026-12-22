# Changelog

Alle nennenswerten Änderungen am Package `ithilbert/alerts`.

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/1.1.0/).

## Unveröffentlicht

## 3.1.0 – 2026-12-22

### Hinzugefügt

- Nachversand (#4620): Scheitern alle Kanäle, bleibt die Meldung verschlüsselt abgelegt und wird nachgeschickt, alle 5 Minuten über den Scheduler (`alerts:nachversand`) und nach der nächsten erfolgreichen Meldung. Nach jedem Fehlschlag wartet sie länger (10 Minuten bis 6 Stunden). Höchstens 50 Meldungen, je 3 Tage. Bisher war sie verloren.

### Geändert

- `ALERTS_IP_KUERZEN` (#4618): IPv6-Adressen behalten nur noch die ersten 48 statt 64 Bit (`2001:db8:1234:5678::1` → `2001:db8:1234::`). 64 Bit bezeichnen oft genau einen Anschluss. IPv4 bleibt wie bisher.

### Behoben

- Der Besucher wartet nicht mehr auf den Versand (#4620): In Web-Anfragen gehen Meldungen erst nach der Antwort raus. Bisher hielt ein langsamer Mailserver zum Beispiel eine 404-Seite 10 Sekunden auf. Befehle, Scheduler und Queue-Worker verschicken weiter sofort.
- Ein nicht beschreibbares Log verhindert keine Meldung und keinen zweiten Kanal mehr (#4620).

### Upgrade

- Nur bei eigenen Tests, die den HTTP-Kernel direkt aufrufen: Die Meldung ist erst nach `terminate()` verschickt. `$this->get()` und die übrigen Testhelfer rufen das selbst auf.

## 3.0.3 – 2026-12-22

### Behoben

- 403-Meldungen (#4564): Telegram nennt bei Routen mit Parametern das Routen-Muster statt der Adresse, und der lesbare Teil des Fingerabdrucks ist ebenfalls das Muster. Bisher standen Parameterwerte in Telegram, ntfy, Postfach und Freigabe-Link. Die volle Adresse steht weiter in der Mail.

### Upgrade

- Fingerabdrücke von 403 auf Routen mit Parametern ändern sich einmalig; laufende Sperren und Freigabe-Links dazu greifen danach nicht mehr.

## 3.0.2 – 2026-12-22

### Behoben

- Telegram (#4555): Exceptions, Logs und Meldungen über den Port nennen bei Routen mit Parametern das Routen-Muster (`/kontaktformular/file/{hash}/{name}/{id}`) statt der Adresse. Bisher standen Dateinamen und nutzbare Download-Links in der Nachricht. Die volle Adresse steht weiter in der Mail; Routen ohne Parameter ändern sich nicht.
- Port `AktuelleAnfrage` um `urlMuster()` ergänzt, `Vorfall` um `urlMuster`.

### Upgrade

- Nur bei veröffentlichter Telegram-Vorlage (`resources/views/vendor/alerts/telegram/alert.blade.php`): `$alert->vorfall->url` durch `$alert->vorfall->urlMuster` ersetzen.
- Nur bei eigener Implementierung des Ports `AktuelleAnfrage` (auch in Tests): Methode `urlMuster()` ergänzen.

## 3.0.1 – 2026-12-22

### Behoben

- 404-Sammelmail (#4498): Scheitert der Versand auf allen Kanälen, endet `alerts:404-sammelmail` mit Exit-Code 1 statt „Verschickt“ zu melden, und die Tagessammlung bleibt erhalten. Der tägliche Lauf holt nicht verschickte Tage nach, je Tag eine Mail. Die Aufbewahrung (höchstens 3 Tage nach dem Tag) verlängert sich nicht; abgelaufene Sammlungen löscht der Lauf auch in den Cache-Stores `file` und `database`.
- Ports: `Tagessammlung404` um `legeZurueck()` ergänzt; `AlertVersand::sende()` wirft `VersandGescheitert`, wenn alle versuchten Kanäle scheitern.

## 3.0.0 – 2026-12-22

### Geändert (Standardverhalten aller Apps, #4467)

- Ein 404 auf das Impressum (`impressum`, `imprint`, `*/impressum`, `*/imprint`) geht ohne eigene Einstellung sofort mit `[DRINGEND]` raus.
- `alerts.erfassung.http_404_dringend` in der `config/alerts.php` eines Projekts **ergänzt** den Standard, statt ihn zu ersetzen. `ALERTS_404_DRINGEND` kommt ebenfalls dazu. Alle anderen Listen ersetzt das Projekt weiterhin.
- Scanner-Liste der 404-Erfassung erweitert, nur im Wurzelpfad: `openapi.json`, `appsettings.json`, `env-config.js`, `storage/logs/*`.

### Upgrade

- Composer-Bedingung auf `^3.0` heben (bei `dev-main` nichts zu tun). Von 1.x kommend gelten auch die Upgrade-Hinweise zu 2.0.0 (Cron `schedule:run`).
- Weitere Rechtsseiten (Datenschutz, AGB, Widerruf, Barrierefreiheit) in `config/alerts.php` unter `erfassung.http_404_dringend` eintragen; Beispiel in der README.

## 2.0.1 – 2026-12-21

### Behoben

- 404-Sammelmail (#4451): Der Befehl entnimmt die Tagessammlung unter derselben Sperre wie das Sammeln (Lesen und Leeren in einem Schritt). Ein 404, der während des Versands eintrifft, geht nicht mehr verloren, sondern kommt mit der nächsten Sammelmail. Port `Tagessammlung404`: `leere()` ersetzt durch `entnimm()`.

## 2.0.0 – 2026-12-21

### Geändert (Standardverhalten aller Apps, #4450)

- 404 werden nicht mehr einzeln gemeldet, sondern als **eine Sammelmail pro Tag** (`alerts:404-sammelmail`, vom Package täglich um `ALERTS_404_SAMMELMAIL_UHRZEIT`, Standard 07:00, im Scheduler eingetragen). Oben „Eigene tote Links“, darunter „Weitere 404“ (jetzt auch ohne oder mit fremdem Referer); je Pfad Anzahl, Referer, Quellen. Scanner- und Ignorier-Pfade bleiben draußen.
- Exceptions und Log-Einträge ab `critical` tragen `[DRINGEND]` vor dem Betreff (auch Telegram, ntfy, Postfach).

### Neu

- `ALERTS_404_DRINGEND` (Config `alerts.erfassung.http_404_dringend`): 404 auf diesen Pfaden (z. B. `impressum,datenschutz,agb`) gehen sofort mit `[DRINGEND]` raus. Standard: leer.
- `ALERTS_404_SAMMELMAIL_UHRZEIT`, `alerts.erfassung.http_404_sammelmail.pfade` (Standard 100).

### Entfernt

- Mail „Häufung von 404 (eine Quelle)“ und die Einstellung `http_404_sammeln` (`ALERTS_HTTP_404_SAMMELN_AB`, `ALERTS_HTTP_404_SAMMELN_FENSTER`); gesetzte Werte werden ignoriert.
- `Drosselung::zaehleImFenster()` und `Domain\Fensterstand` (nur intern genutzt).

### Upgrade

- Composer-Bedingung auf `^2.0` heben (bei `dev-main` nichts zu tun).
- Cron `* * * * * php artisan schedule:run` muss laufen, sonst kommt keine Sammelmail (`php artisan schedule:list` zeigt `alerts:404-sammelmail`).
- Dringende Pfade je Website in `.env` setzen: `ALERTS_404_DRINGEND="impressum,datenschutz,agb,widerruf"`.

## 1.3.3 – 2026-12-21

### Behoben

- Scanner-Liste der 404-Erfassung erweitert (#4448): Konfig-Sonden im Wurzelpfad (`.vite/*`, `asset-manifest.json`, `env.js`, `env.json`, `runtime-config.js`, `runtime-config.json`, `firebase-config.json`, `.well-known/openid-configuration`) lösen keine Mail mehr aus. `.env.production` deckte `.env.*` schon ab. Eigene Listen in `http_404_scanner` bleiben unberührt.

## 1.3.2 – 2026-12-20

### Behoben

- Scanner-Liste der 404-Erfassung erweitert (#4427): Source-Maps (`*.map`), `config.json`, `config.js`, `telescope`, `telescope/*`, `_ignition/*`, Joomla-Pfade (`administrator/*`, `plugins/system/*`, `language/*/*.ini`) sowie `livewire/update` und `public/livewire/*` lösen keine Mail mehr aus. Eigene Listen in `http_404_scanner` bleiben unberührt.

## 1.3.1 – 2026-12-14

### Behoben

- Drosselung bei Cache-Ausfall (#3342): Fällt der Cache-Store aus (z.B. `database`-Store ohne Datenbank), ging bisher jede Ausnahme einzeln raus. Jetzt greift eine Ersatz-Sperre im Dateisystem (`ALERTS_ERSATZ_PFAD`, Standard `storage/framework/alerts-drosselung`) mit Sperre und Sammelmeldung. `alerts:reset` räumt sie mit. Scheitert auch sie, wird wie bisher ohne Sperre gemeldet. Bei gesundem Store ändert sich nichts.

## 1.3.0 – 2026-11-22

### Hinzugefügt

- Kanal `ntfy`: Push über einen eigenen ntfy-Server per HTTP-POST auf `<url>/<topic>`. Einrichtung über `ALERTS_NTFY_URL`, `ALERTS_NTFY_TOPIC`, `ALERTS_NTFY_TOKEN` (Bearer, leer = offener Server), `ALERTS_NTFY_PRIORITAET` (Standard `default`) und `ALERTS_NTFY_TAGS` (Standard `warning`). Ohne URL oder Topic wird der Kanal still übersprungen.
- Kanal `datenbank`: Postfach in der Tabelle `alerts_postfach`. Die Migration liegt im Paket (`php artisan migrate`) und ist als Tag `alerts-migrations` publizierbar.
- Port `ITHilbert\Alerts\Contracts\Postfach` mit `abholen(int $limit = 50)`: liefert offene Meldungen, älteste zuerst, und markiert sie als zugestellt.
- Abholen per HTTP: `POST /<alerts.freigabe.prefix>/postfach/abholen` mit `Authorization: Bearer <token>` (Env `ALERTS_POSTFACH_TOKEN`). Ohne Token ist die Route aus (404), falsches Token ergibt 401. Gedrosselt auf 30 Aufrufe je Minute und IP.
- Push-Text für ntfy und Postfach ohne URL der Anfrage und ohne Details. Der Fehlertext ist standardmäßig aus (`ALERTS_NTFY_FEHLERTEXT`, `ALERTS_DATENBANK_FEHLERTEXT`).
- Die Kanäle `ntfy` und `datenbank` sind gültige Namen in `alerts.channels` und in `alerts.kanaele.<quelle>` (Env `ALERTS_KANAELE_<QUELLE>`).
- Ausfall eines Kanals (z.B. ntfy nicht erreichbar, Tabelle `alerts_postfach` fehlt) stoppt die anderen Kanäle nicht; die Warnung im Log enthält weder Token noch ntfy-URL.
- Der Standard von `alerts.channels` bleibt `mail,telegram`. Ohne Umstellung ändert sich nichts.

## 1.2.0 – 2026-11-16

### Hinzugefügt

- Mail-Empfänger je Quelle: `alerts.mail.to_je_quelle.<quelle>` (Env `ALERTS_MAIL_TO_<QUELLE>`), leer = `alerts.mail.to`.
- Kanäle je Quelle per Env: `ALERTS_KANAELE_<QUELLE>` (kommagetrennt); nicht gesetzt oder leer = alle aktiven Kanäle.
- Projekt-Config: Eine `config/alerts.php` im Projekt braucht nur die abweichenden Schlüssel, die Paket-Config wird rekursiv zusammengeführt. Listen werden ersetzt, nicht positionsweise gemischt.
- Kanäle je Quelle: `alerts.kanaele.<quelle>` (`exception`, `log`, `meldung`, `404`, `403`) mit Liste aus `mail`/`telegram`. Nicht gesetzt = alle aktiven Kanäle wie bisher, leere Liste = kein Versand. Unbekannte Kanalnamen werden ignoriert und als Warnung geloggt.
- Port `ITHilbert\Alerts\Contracts\AlertReporter` mit `melde(Meldung $meldung)` zur Auflösung per Dependency Injection.
- Value Object `ITHilbert\Alerts\Domain\Meldung` mit benannten Parametern `schluessel`, `titel`, `fehlertext`, `details`. Ungültige Schlüssel werfen `UngueltigerSchluessel`.
- Automatische Erfassung unbehandelter Exceptions über den Exception-Handler (`reportable`). Fingerabdruck aus Klasse, Datei und Zeile, ohne Meldungstext.
- Log-Erfassung ab Level `critical`, `alert` und `emergency`. Kontext-Schlüssel `alert_key` überschreibt den Fingerabdruck.
- Exception im Log-Kontext (`exception`) nutzt denselben Fingerabdruck wie die Exception-Erfassung. Dadurch entsteht nur eine Meldung.
- Log-Fingerabdruck ohne `alert_key` normalisiert Ziffernfolgen (`\d+` wird zu `#`), damit z.B. „Import 17“ und „Import 18“ eine Meldung ergeben.
- Erfassung von 404 nur bei Referer der eigenen Domain (`APP_URL`) und von 403 nur bei angemeldetem Nutzer.
- 404-Rauschen: Keine Meldung mehr, wenn der Referer-Pfad dem angefragten Pfad entspricht (Groß-/Kleinschreibung, Prozent-Kodierung, abschließender `/`, Schema, Query-String egal). Neue Einstellung `alerts.erfassung.http_404_ignorieren` (Env `ALERTS_HTTP_404_IGNORIEREN`, kommagetrennt, Muster wie `Request::is()`) für bewusst entfernte Pfade. Standard leer.
- Drosselung pro Fingerabdruck über Cache-Sperre (atomar per `add`), Standard 24 h, mit Zähler und Sammelmeldung „X× seit letzter Meldung“.
- Befehl `php artisan alerts:reset {fingerabdruck}` zur Freigabe einer Sperre. Mit `--all` werden alle Sperren aufgehoben.
- Signierter, zeitlich begrenzter Freigabe-Link (Standard 7 Tage) in jeder Nachricht. GET zeigt eine Bestätigungsseite, erst POST mit CSRF-Token gibt frei. Route gedrosselt (`throttle:6,1`).
- Kanal Mail über Laravel Notifications mit konfigurierbaren Empfängern und optionalem Mailer.
- Kanal Telegram über Adapter mit Laravels HTTP-Client, synchron, Timeout 5 s, Bot-Token nie im Log.
- Fehlertext je Kanal schaltbar (`ALERTS_MAIL_FEHLERTEXT` Standard `true`, `ALERTS_TELEGRAM_FEHLERTEXT` Standard `false`).
- Schalter `ALERTS_ENABLED` zum kompletten Abschalten von Erfassung und Versand.
- Veröffentlichbare Konfiguration (`alerts-config`) und Vorlagen (`alerts-views`). Die Freigabe-Seiten kommen ohne externe Assets aus.
- Testsuite auf Basis von Orchestra Testbench.
- Scanner-Liste `alerts.erfassung.http_404_scanner` (nur in `config/alerts.php`, keine Umgebungsvariable): Pfade typischer Scanner (`.env`, `.git`, WordPress, phpMyAdmin, GraphQL, `mailto:`/`tel:`, Backups) werden nicht gemeldet. Eigener Schlüssel, gilt zusätzlich zu `http_404_ignorieren`; eigene Liste ersetzt den Standard, `[]` schaltet ihn ab.
- Scanner-Liste um Sitemap-Varianten ergänzt (`sitemap_index.xml`, `wp-sitemap.xml`, `sitemap.xml.gz`, `sitemap_index.xml.gz`, `sitemap-index.xml`, `sitemap-index.xml.gz`, `sitemaps.xml`): Diese Pfade werden nicht gemeldet. `/sitemap.xml` und normale Pfade wie `/sitemap-seite` bleiben meldepflichtig (#946).
- Sammelmeldung „Häufung von 404 (eine Quelle)“: Mehr als `alerts.erfassung.http_404_sammeln.ab` (Env `ALERTS_HTTP_404_SAMMELN_AB`, Standard 5) meldepflichtige 404 einer IP innerhalb von `fenster_sekunden` (Env `ALERTS_HTTP_404_SAMMELN_FENSTER`, Standard 60) ergeben genau eine Sammelmeldung mit Anzahl und Pfaden; weitere 404 der IP im Fenster erzeugen keine Meldung. Die Zählung läuft über den Port `Drosselung` (neue Methode `zaehleImFenster()`), im Cache nur mit gehashter IP.
- 404-, Sammel- und 403-Meldungen enthalten `IP` und `User-Agent` (gekürzt auf 200 Zeichen). Neuer Schalter `ALERTS_IP_KUERZEN` (Standard `false`) kürzt die angezeigte IP.
- Mail: URL, Detail `Referer` und die ausgeschriebene Freigabe-Adresse sind klickbare Links (nur `http://`/`https://`, sonst Text). Wer die Mail-Vorlage veröffentlicht hat, übernimmt das neue Partial `mail/adresse.blade.php`.

### Geändert

- 404-Häufung: Standard jetzt `ab` 1 und `fenster_sekunden` 600 (vorher 5/60).

### Hinweise

- Fehler innerhalb des Packages lösen keine neue Meldung aus (Wiedereintritts-Schutz).
- Ungültiger `alert_key` im Log-Kontext wird als Warnung geloggt, danach wird auf den abgeleiteten Fingerabdruck zurückgefallen.
- Schlägt ein Kanal fehl, wird das auf `warning` geloggt. Der andere Kanal wird trotzdem bedient und die Sperre bleibt gesetzt.
- Eigene Implementierungen von `ITHilbert\Alerts\Application\Drosselung` müssen die neue Methode `zaehleImFenster()` umsetzen.
- Hinter einem Proxy braucht `Request::ip()` `TrustProxies`, sonst zählen alle Aufrufe als eine Quelle.
