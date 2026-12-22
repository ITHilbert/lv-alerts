# Alerts

Basis-Package `ithilbert/alerts` für Störungsmeldungen per Mail, Telegram, ntfy (Push über einen
eigenen Server) oder Postfach in der Datenbank. Es ist für
**jedes** Laravel-Projekt gedacht und wird dort einmal installiert. Andere Packages
melden Störungen über den Port `AlertReporter`, ohne die Kanäle zu kennen.

Das Package erfasst automatisch unbehandelte Exceptions, kritische Log-Einträge sowie
404- und 403-Antworten. 404 kommen als **eine Sammelmail pro Tag**; sofort und mit `[DRINGEND]` im
Betreff gehen nur Exceptions, kritische Log-Einträge und 404 auf festgelegten Pfaden (z. B. Impressum)
raus. Wiederholungen werden pro Fehlerursache gedrosselt. Nach der
Behebung gibt der Entwickler die Sperre per Befehl oder signiertem Link wieder frei.

## Installation

Das Package liegt auf GitHub (privates Repository). In der `composer.json` des Projekts
das VCS-Repository eintragen:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/ITHilbert/alerts.git"
    }
]
```

Dann installieren:

```bash
composer require ithilbert/alerts
```

Solange noch kein Release-Tag existiert, mit `composer require ithilbert/alerts:dev-main`
installieren.

Da das Repository privat ist, braucht Composer Zugriff auf GitHub (z.B. über einen
GitHub-Token in `auth.json` oder `COMPOSER_AUTH`).

Die Konfiguration ist optional. Das Package bringt Standardwerte mit und bindet sie selbst ein.
Veröffentlichen nur nötig, wenn Werte in `config/alerts.php` angepasst werden sollen:

```bash
php artisan vendor:publish --tag=alerts-config
```

Die ServiceProvider-Registrierung erfolgt über Laravel-Auto-Discovery.

Voraussetzungen: PHP ^8.5, Laravel ^12.

## Konfiguration (`.env`)

Alle Werte stammen aus `src/Config/alerts.php`. Die Spalte „Standard“ zeigt den Wert ohne
gesetzte Variable.

| Variable | Standard | Bedeutung |
|---|---|---|
| `ALERTS_ENABLED` | `true` | `false`, `0`, `off` oder `no` schaltet Erfassung und Versand komplett ab (`true`, `1`, `on`, `yes` oder nicht gesetzt = aktiv; Wertung wie `filter_var` mit `FILTER_VALIDATE_BOOL`, gilt für alle Bool-Schalter). Sinnvoll für lokale Entwicklung und Tests. |
| `ALERTS_CHANNELS` | `mail,telegram` | Aktive Kanäle, kommagetrennt. Gültig: `mail`, `telegram`, `ntfy`, `datenbank` (Postfach). `ntfy` und `datenbank` brauchen Einrichtung, siehe „Push-Kanäle“. |
| `ALERTS_MAIL_TO` | leer | Empfänger, kommagetrennt. Leer = Mail-Kanal inaktiv. |
| `ALERTS_MAIL_TO_<QUELLE>` | leer | Empfänger je Quelle (`EXCEPTION`, `LOG`, `MELDUNG`, `404`, `403`), kommagetrennt. Leer = `ALERTS_MAIL_TO`. |
| `ALERTS_KANAELE_<QUELLE>` | nicht gesetzt | Kanäle je Quelle (`EXCEPTION`, `LOG`, `MELDUNG`, `404`, `403`), kommagetrennt, z.B. `mail`. Nicht gesetzt oder leer = alle aktiven Kanäle. |
| `ALERTS_MAILER` | leer | Name eines Mailers aus `config/mail.php`. Leer = `MAIL_MAILER`. |
| `ALERTS_MAIL_FEHLERTEXT` | `true` | Fehlertext (Exception-Meldung bzw. Fehlertext des Ports) in der Mail. |
| `ALERTS_TELEGRAM_BOT_TOKEN` | leer | Token des Bots von BotFather. Leer = Telegram-Kanal inaktiv. |
| `ALERTS_TELEGRAM_CHAT_ID` | leer | Chat-ID des Empfängers (Person oder Gruppe). Leer = Telegram-Kanal inaktiv. |
| `ALERTS_TELEGRAM_FEHLERTEXT` | `false` | Fehlertext in der Telegram-Nachricht. Standard aus Datenschutzgründen aus, siehe unten. |
| `ALERTS_TELEGRAM_TIMEOUT` | `5` | Gesamt-Timeout des Telegram-Aufrufs in Sekunden. |
| `ALERTS_TELEGRAM_CONNECT_TIMEOUT` | `3` | Verbindungs-Timeout in Sekunden. |
| `ALERTS_NTFY_URL` | leer | Basis-URL des eigenen ntfy-Servers, z.B. `https://ntfy.example.org`. Leer (oder ohne Topic) = ntfy-Kanal inaktiv. Ein abschließender `/` wird ignoriert. |
| `ALERTS_NTFY_TOPIC` | leer | Topic, an das gesendet wird (`<url>/<topic>`). Leer = ntfy-Kanal inaktiv. |
| `ALERTS_NTFY_TOKEN` | leer | Access-Token des ntfy-Servers (Bearer). Leer = kein `Authorization`-Header (offener Server). |
| `ALERTS_NTFY_PRIORITAET` | `default` | ntfy-Priorität: `min`, `low`, `default`, `high` oder `urgent`. |
| `ALERTS_NTFY_TAGS` | `warning` | ntfy-Tags, kommagetrennt (ntfy-Emoji-Kürzel, z.B. `warning,rotating_light`). |
| `ALERTS_NTFY_FEHLERTEXT` | `false` | Fehlertext im Push-Text. Standard aus, siehe „Fehlertext je Kanal“. |
| `ALERTS_NTFY_TIMEOUT` | `5` | Gesamt-Timeout des ntfy-Aufrufs in Sekunden. |
| `ALERTS_NTFY_CONNECT_TIMEOUT` | `3` | Verbindungs-Timeout des ntfy-Aufrufs in Sekunden. |
| `ALERTS_DATENBANK_FEHLERTEXT` | `false` | Fehlertext im Postfach-Eintrag des Kanals `datenbank`. Standard aus. |
| `ALERTS_POSTFACH_TOKEN` | leer | Bearer-Token für das Abholen per HTTP (`POST /alerts/postfach/abholen`). Leer = Route aus (404). |
| `ALERTS_SPERRE_STUNDEN` | `24` | Sperrdauer pro Fingerabdruck in Stunden. Dezimalwerte sind erlaubt. |
| `ALERTS_CACHE_STORE` | leer | Cache-Store für Sperren. Leer = Standard-Store der App. |
| `ALERTS_ERSATZ_PFAD` | `storage/framework/alerts-drosselung` | Verzeichnis der Ersatz-Sperre, wenn der Cache-Store ausfällt. |
| `ALERTS_EXCEPTIONS` | `true` | Unbehandelte Exceptions erfassen. |
| `ALERTS_LOG` | `true` | Log-Einträge ab Level `critical` erfassen. |
| `ALERTS_HTTP_404` | `true` | 404 erfassen (Tagessammlung und dringende Pfade). `false` = keine 404-Meldungen. |
| `ALERTS_404_DRINGEND` | leer | Weitere kommagetrennte Pfad-Muster, deren 404 **sofort** als `[DRINGEND]` gemeldet werden, z. B. `datenschutz,agb,widerruf`. Das Impressum (`impressum`, `imprint`, `*/impressum`, `*/imprint`) ist immer dringend. Muster wie bei `ALERTS_HTTP_404_IGNORIEREN`; führender `/` und Leerzeichen egal. Gilt mit und ohne Referer und vor Ignorier- und Scanner-Liste. Leer = nur das Impressum. In `config/alerts.php` auch als Array (`http_404_dringend`); alle Einträge kommen zusammen. |
| `ALERTS_404_SAMMELMAIL_UHRZEIT` | `07:00` | Uhrzeit (`app.timezone`), zu der der Scheduler die Sammelmail des Vortags verschickt. |
| `ALERTS_HTTP_404_IGNORIEREN` | leer | Kommagetrennte Pfad-Muster, deren 404 nicht gemeldet werden (z.B. `entwickler/*,manifest.json`). Muster wie bei `Request::is()`: ohne führenden `/`, `*` als Platzhalter, Groß-/Kleinschreibung egal. In `config/alerts.php` auch als Array. |
| `ALERTS_IP_KUERZEN` | `false` | IP in 404- und 403-Meldungen gekürzt anzeigen: IPv4 mit letztem Block 0 (`203.0.113.57` → `203.0.113.0`), IPv6 mit den ersten 48 Bit (`2001:db8:1234:5678::1` → `2001:db8:1234::`). Nicht kürzbare Werte erscheinen als „unbekannt“. Gilt auch für die Quellen in der Sammelmail. |
| `ALERTS_HTTP_403` | `true` | 403 bei angemeldetem Nutzer erfassen. |
| `ALERTS_FREIGABE_TAGE` | `7` | Gültigkeit des Freigabe-Links in Tagen. |

Nicht über `.env` einstellbar (nur in `config/alerts.php`):

- `alerts.telegram.api_url` ist fest auf `https://api.telegram.org` gesetzt. So kann kein
  Env-Fehler den Bot-Token an einen fremden Host senden.
- `alerts.drosselung.prefix` (`alerts`) und `alerts.freigabe.prefix` (`alerts`) bestimmen
  Cache-Präfix und URL-Präfix der Freigabe-Routen.
- `alerts.freigabe.middleware` (Standard `web`, `throttle:6,1`) schützt die Freigabe-Route.
- `alerts.erfassung.http_404_scanner` ist die Liste der Scanner-Muster (siehe „Was wird erfasst“).
  Bewusst ohne Umgebungsvariable.

Ein aktiver Kanal ohne vollständige Konfiguration wird still übersprungen. Ist in
`ALERTS_CHANNELS` also `telegram` gesetzt, ohne Token oder Chat-ID, passiert nichts
und es erscheint kein Hinweis.

`APP_NAME` und `APP_ENV` stehen in jeder Nachricht. `APP_URL` muss das öffentliche Projekt-URL
sein, weil daraus der Freigabe-Link gebaut wird und die Erkennung interner 404-Referer darauf beruht.

## Projekt-Config (`config/alerts.php`)

Eine eigene `config/alerts.php` im Projekt muss nur die **abweichenden Schlüssel** enthalten.
Alle übrigen behalten den Paket-Standard, auch Schlüssel im selben Abschnitt. Die
Konfiguration wird rekursiv zusammengeführt. **Listen werden ersetzt**, nicht nach Position
zusammengeführt: Eine Projekt-Liste für `http_404_ignorieren` oder eine Kanalliste gilt
vollständig anstelle der Liste des Pakets. Die Scanner-Muster stehen deshalb unter einem
**eigenen Schlüssel** `http_404_scanner`: Eine Projekt-Liste in `http_404_ignorieren` ergänzt sie,
statt sie zu verdrängen. Wer die Scanner-Liste ändern will, setzt `http_404_scanner` selbst –
eine eigene Liste ersetzt den Standard, `[]` schaltet ihn ab.

**Ausnahme `http_404_dringend`:** Diese Liste **ergänzt** den Standard. Das Impressum bleibt immer
dringend, Einträge aus `ALERTS_404_DRINGEND` gelten zusätzlich. Eine Website mit weiteren
Rechtsseiten braucht nur:

```php
// config/alerts.php
return [
    'erfassung' => [
        'http_404_dringend' => ['datenschutz', 'agb', 'widerruf', 'barrierefreiheit'], // zusätzlich zum Impressum
    ],
];
```

Beispiel mit mehreren Abschnitten:

```php
// config/alerts.php
return [
    'erfassung' => [
        'http_404_ignorieren' => ['entwickler/*', 'manifest.json'], // gilt zusätzlich zu http_404_scanner
        // 'http_404_scanner' => [],        // Scanner-Standard abschalten
        'http_404_dringend' => ['datenschutz'],             // zusätzlich zu Impressum und ALERTS_404_DRINGEND
        'http_404_sammelmail' => ['pfade' => 50],           // höchstens 50 Pfade in der Sammelmail (Standard 100)
    ],
    'kanaele' => [
        '404' => ['mail'],                // 404 nur per Mail
        'exception' => ['mail', 'telegram'],
        'log' => [],                      // Log-Einträge werden nicht verschickt
    ],
];
```

### Kanäle je Quelle (`alerts.kanaele`)

Schlüssel sind die Quellen `exception`, `log`, `meldung`, `404` und `403`, Werte Listen mit
`mail`, `telegram`, `ntfy` und/oder `datenbank`.

- Nicht gesetzt: der Alert geht wie bisher über alle aktiven Kanäle aus `ALERTS_CHANNELS`.
- Leere Liste: für diese Quelle wird nichts verschickt.
- Ein Kanal der Liste wird nur genutzt, wenn er in `ALERTS_CHANNELS` aktiv und eingerichtet ist
  (sonst kein Versand über ihn, keine Warnung).
- Unbekannte Namen (z.B. `sms`) werden ignoriert und als `warning` ins Log geschrieben.
  Groß-/Kleinschreibung und Leerzeichen zählen nicht.
- Drosselung und Freigabe hängen weiter nur am Fingerabdruck, nicht am Kanal.
- Per Env: `ALERTS_KANAELE_<QUELLE>`, z.B. `ALERTS_KANAELE_404=mail`. Nicht gesetzt oder leer = Eintrag fehlt (alle aktiven Kanäle).

### Mail-Empfänger je Quelle (`alerts.mail.to_je_quelle`)

`alerts.mail.to_je_quelle.<quelle>` (Env `ALERTS_MAIL_TO_<QUELLE>`) überschreibt für diese Quelle
die Empfänger aus `ALERTS_MAIL_TO`. Leer, nur Leerzeichen oder Kommas = Rückfall auf `ALERTS_MAIL_TO`.

## Telegram einrichten

1. **Bot anlegen:** In Telegram den Kontakt `@BotFather` öffnen, `/newbot` senden und Namen
   sowie Benutzernamen (Endung `bot`) vergeben. BotFather liefert den Token. Er gehört
   nur in die `.env` (`ALERTS_TELEGRAM_BOT_TOKEN`) und nie ins Repository.
2. **Chat öffnen:** Den neuen Bot in Telegram anschreiben und `/start` senden. Bei einer
   Gruppe den Bot in die Gruppe aufnehmen und dort eine Nachricht schreiben.
3. **Chat-ID ermitteln:** Im Browser aufrufen:

   ```
   https://api.telegram.org/bot<TOKEN>/getUpdates
   ```

   In der Antwort steht bei `"chat":{"id": ...}` die Chat-ID. Gruppen-IDs sind negativ
   und beginnen mit `-`. Die ID in `ALERTS_TELEGRAM_CHAT_ID` eintragen.

   `getUpdates` liefert nur Nachrichten, die nicht älter als etwa 24 Stunden sind und noch nicht
   per Webhook abgeholt wurden. Ist die Antwort leer, eine neue Nachricht schreiben und
   den Aufruf wiederholen.
4. **Test:** Ein Aufruf über den Port (siehe unten) auslösen und prüfen, ob die Nachricht ankommt.

## Push-Kanäle (ntfy und Postfach)

Zwei weitere Kanäle liefern die Meldung ohne Mail und ohne Telegram:

- **`ntfy`:** Push über einen eigenen ntfy-Server. Gesendet wird per HTTP-POST auf `<url>/<topic>`.
- **`datenbank`:** Postfach in der Tabelle `alerts_postfach`. Jede Meldung bleibt dort offen, bis
  ein Empfänger sie abholt. Es gibt keinen Dienst eines Drittanbieters dazwischen.

Beide Kanäle sind nur aktiv, wenn sie in `ALERTS_CHANNELS` stehen. Der Standard bleibt
`mail,telegram`, ohne Eintrag ändert sich also nichts. Ein Kanal ohne vollständige Einrichtung
wird still übersprungen (ntfy ohne URL oder Topic). Schlägt ein Kanal im Betrieb fehl (ntfy
antwortet mit 500 oder ist nicht erreichbar, Postfach-Tabelle fehlt), steht eine Warnung im Log.
Die anderen Kanäle laufen trotzdem. Die Warnung enthält weder Token noch ntfy-URL samt Topic.

### ntfy einrichten

1. Auf dem eigenen ntfy-Server ein Topic wählen. Ist das Topic per Token geschützt, den
   Access-Token bereithalten.
2. In der `.env` eintragen (Beispiel):

   ```
   ALERTS_CHANNELS=mail,telegram,ntfy
   ALERTS_NTFY_URL=https://ntfy.example.org
   ALERTS_NTFY_TOPIC=betrieb-alarm
   ALERTS_NTFY_TOKEN=<access-token>
   ALERTS_NTFY_PRIORITAET=high
   ALERTS_NTFY_TAGS=warning,rotating_light
   ```

   Der Token gehört nur in die `.env`, nie ins Repository.

Was auf dem Gerät ankommt:

- **Titel:** `[<Projekt>] <Titel>`. Zeilenumbrüche im Titel werden zu Leerzeichen.
- **Text:** Projekt, Umgebung, Quelle, Fingerabdruck, Zeitpunkt, Ort (Datei:Zeile), Wiederholungen
  und der Freigabe-Link. Die URL der Anfrage und die Details der Meldung stehen **nicht** darin,
  sie können IP, Pfad oder Referer enthalten. Der Fehlertext steht nur mit
  `ALERTS_NTFY_FEHLERTEXT=true`.
- **Priorität und Tags:** `ALERTS_NTFY_PRIORITAET` (`min`, `low`, `default`, `high`, `urgent`) und
  `ALERTS_NTFY_TAGS`.
- **Tipp auf die Nachricht:** öffnet die Freigabe-Seite (Header `Click`).

Timeouts: 5 s gesamt, 3 s für den Verbindungsaufbau (`ALERTS_NTFY_TIMEOUT`,
`ALERTS_NTFY_CONNECT_TIMEOUT`). Der Versand läuft im selben PHP-Prozess, ohne Queue.

### Ohne ntfy: nur das Postfach

Wer keinen ntfy-Server betreibt, kann Meldungen nur im Postfach sammeln und selbst abholen.

1. **Migration:** Das Paket bringt die Tabelle `alerts_postfach` mit. Ausführen mit
   `php artisan migrate`. Ohne diesen Schritt fehlt die Tabelle, und der Kanal `datenbank`
   schreibt nur eine Warnung ins Log.
2. **`.env`:**

   ```
   ALERTS_CHANNELS=mail,telegram,datenbank
   ALERTS_POSTFACH_TOKEN=<langes-zufaelliges-token>
   ```

   `ALERTS_POSTFACH_TOKEN` leer = Abholen per HTTP ist aus, die Route antwortet dann mit 404.
3. **Abholen per HTTP:**

   ```bash
   curl -X POST https://<APP_URL>/alerts/postfach/abholen \
        -H "Authorization: Bearer <token>"
   ```

   Die Antwort ist `{"nachrichten": [...]}` mit den offenen Meldungen (Felder `id`, `projekt`,
   `umgebung`, `quelle`, `titel`, `text`, `fingerabdruck`, `erstellt`), älteste zuerst, höchstens
   50 je Aufruf. Sie gelten danach als zugestellt und kommen bei einem zweiten Aufruf nicht
   wieder. Fehlt das Token oder ist es falsch, antwortet die Route mit 401 und markiert nichts.
   Die Route ist auf 30 Aufrufe je Minute und IP gedrosselt. Der Pfad `alerts` entspricht
   `alerts.freigabe.prefix`.
4. **Abholen im Code:** Der Port `ITHilbert\Alerts\Contracts\Postfach` liefert dieselben Meldungen
   als `PostfachNachricht`-Objekte, z.B. für einen eigenen Befehl oder ein MCP-Tool der Host-App:

   ```php
   $nachrichten = $postfach->abholen(); // höchstens 50, markiert sie als zugestellt
   ```

Das Paket bereinigt das Postfach nicht. Zugestellte Zeilen bleiben in `alerts_postfach`, bis der
Betreiber sie entfernt. Der Text im Postfach ist derselbe wie beim ntfy-Push (ohne URL und Details).

## Was wird erfasst

| Quelle | Auslöser | Fingerabdruck | Titel |
|---|---|---|---|
| Exception (`Exception`) | Unbehandelte Exception, die Laravel meldet. `dontReport`-Exceptions (z.B. `ValidationException`, `HttpException`) bleiben außen vor. | `exception.<klasse>.<hash>` | Klassenname ohne Namespace |
| Log (`Log`) | `Log::critical()`, `Log::alert()`, `Log::emergency()`. `error` und darunter lösen nichts aus. | In dieser Reihenfolge: gültiger `alert_key` im Kontext; Exception im Kontext (`exception`) → wie bei der Exception-Erfassung; sonst `log.<meldung-normalisiert>.<hash>` | Log-Meldung |
| 404 dringend (`404`) | Antwort 404 auf das Impressum oder einen Pfad aus `http_404_dringend` (`ALERTS_404_DRINGEND`), mit oder ohne Referer. Sofort, Betreff mit `[DRINGEND]`. Details: `Referer`, `IP`, `User-Agent`. | `404.<pfad>.<hash>` | „Seite nicht gefunden (404)“ |
| 404-Sammelmail (`404`) | Alle übrigen 404 eines Tages, außer Pfaden aus `http_404_ignorieren` und `http_404_scanner`. Einmal täglich per Befehl `alerts:404-sammelmail` (siehe unten). | `404.sammelmeldung.<hash>` (je Tag, ohne Drosselung) | „404-Sammelmeldung TT.MM.JJJJ: n Pfade, m Aufrufe“ |
| 403 (`403`) | Antwort 403 und ein angemeldeter Nutzer. Anonyme 403 werden ignoriert. Ohne Sammeln und ohne Ignorierlisten. Details: `IP`, `User-Agent`. | `403.<routen-muster>.<hash>` | „Zugriff verweigert (403)“ |
| Port (`Meldung`) | Aufruf von `AlertReporter::melde()` | genau der übergebene Schlüssel | `titel` aus `Meldung` |

Bei 404 und 403 wird nur der Pfad für den Fingerabdruck verwendet; bei 403 ist davon nur das
Routen-Muster lesbar (`403.kunden-kunde.<hash>`). Der Query-String fehlt in
allen Nachrichten. Die 403-Nachricht enthält keine Nutzerdaten (kein Name, keine ID, keine E-Mail).

Exceptions und Log-Einträge ab `critical` tragen `[DRINGEND]` vor dem Betreff (`[DRINGEND] [<APP_NAME>] <titel>`),
ebenso in Telegram, ntfy und Postfach. Meldungen über den Port und 403 bleiben ohne Kennzeichen.

### 404-Sammelmail

Seit 2.0.0 gibt es keine Einzelmail je 404 und keine Mail „Häufung von 404 (eine Quelle)“ mehr.
Jeder 404 eines Tages (Zeitzone `app.timezone`) landet in der Tagessammlung; der Befehl
`php artisan alerts:404-sammelmail` verschickt die Sammlung des Vortags als **eine** Meldung und leert
sie danach (`--datum=JJJJ-MM-TT` für einen bestimmten Tag; ohne 404 wird nichts verschickt).

**Versand gescheitert:** Nimmt kein eingerichteter Kanal die Meldung an (z. B. `MAIL_FROM_ADDRESS` fehlt),
endet der Befehl mit Exit-Code 1 und die Sammlung bleibt erhalten. Der nächste tägliche Lauf holt sie nach,
je Tag eine eigene Mail, solange die Aufbewahrungsfrist läuft (siehe „Speicher“).

- **Zeitplan:** Das Package trägt den Befehl selbst in den Scheduler ein (täglich um
  `ALERTS_404_SAMMELMAIL_UHRZEIT`, Standard 07:00, `withoutOverlapping`). Die App braucht nur den
  üblichen Cron: `* * * * * cd /pfad/zur/app && php artisan schedule:run >> /dev/null 2>&1`.
  **Ohne diesen Cron kommt keine Sammelmail.** Prüfen: `php artisan schedule:list`.
- **Inhalt:** Oben „Eigene tote Links“ (404 mit Referer der eigenen Domain auf einen anderen Pfad),
  darunter „Weitere 404“ (ohne Referer, fremder Referer, Selbstverweis); je Abschnitt nach Anzahl,
  dann alphabetisch. Je Pfad: Anzahl, bis zu 3 Referer, bis zu 3 Quellen („IP · User-Agent“).
  Höchstens `http_404_sammelmail.pfade` (Standard 100) Pfade, darunter „… und n weitere Pfade (m Aufrufe)“.
  Telegram, ntfy und Postfach bekommen nur die Kopfzeile.
- **Speicher:** Cache-Store der Drosselung, ein Eintrag je Tag, läuft 3 Tage nach dem Tag ab; höchstens
  1000 Pfade je Tag, darüber werden nur Aufrufe gezählt. IP und User-Agent liegen dort nur verschlüsselt
  (`APP_KEY`). Fällt der Cache beim Sammeln aus, bleibt die Anfrage unberührt (Warnung im Log).
- **Kanäle und Empfänger** wie bei der Quelle `404` (`ALERTS_KANAELE_404`, `ALERTS_MAIL_TO_404`).

**Scanner-Liste (`http_404_scanner`):** Automatische Scans setzen den Referer oft selbst auf die
eigene Domain und umgehen so den Referer-Filter. Der Paket-Standard enthält deshalb Muster für
typische Scanner-Ziele: Umgebungsdateien (`.env`, `*.env`, `.env.*`), `.git`, WordPress
(`wp-json`, `wp-login.php`, `wp-admin/*`, `xmlrpc.php` …), phpMyAdmin, GraphQL (`graphql`,
`*/graphql`), falsch aufgelöste `mailto:`/`tel:`-Links, Backups (`*.sql`, `*.bak` …) und
Sitemap-Varianten (`sitemap_index.xml`, `wp-sitemap.xml`, `sitemap.xml.gz`, `sitemaps.xml` …; die
echte `/sitemap.xml` bleibt meldepflichtig), Source-Maps (`*.map`), `config.json` und `config.js`
(nur im Wurzelpfad), Laravel-Debugwerkzeuge (`telescope`, `telescope/*`, `_ignition/*`), Joomla
(`administrator/*`, `plugins/system/*`, `language/*/*.ini`) und Livewire (`livewire/update`,
`public/livewire/*`; `/livewire/livewire.js` bleibt meldepflichtig) sowie Konfig-Sonden im
Wurzelpfad (`.vite/*`, `asset-manifest.json`, `env.js`, `env.json`, `runtime-config.js`,
`runtime-config.json`, `firebase-config.json`, `.well-known/openid-configuration`, `openapi.json`,
`appsettings.json`, `env-config.js`, `storage/logs/*`).
Muster wie bei `http_404_ignorieren` (`Request::is()`, gegen den dekodierten Pfad: `/%2Eenv`
gilt als `.env`). Gewöhnliche Seitenpfade wie `/wp-tipps` oder `/kontakt` trifft kein Muster.

**IP und User-Agent:** 404-, Sammel- und 403-Meldungen enthalten `IP` (`Request::ip()`) und
`User-Agent` (auf 200 Zeichen gekürzt, mit „…“). Fehlt ein Wert, steht dort „unbekannt“. In der
Mail werden beide escaped ausgegeben.

- **Hinter einem Proxy oder Load-Balancer** liefert `Request::ip()` ohne `TrustProxies` die
  Adresse des Proxys. Dann steht in der Sammelmail nur diese eine Quelle. Proxy in `bootstrap/app.php` per `$middleware->trustProxies(at: …)` eintragen.
- **Datenschutz (DSGVO):** Die IP ist ein personenbezogenes Datum. Grundlage ist das berechtigte
  Interesse an der IT-Sicherheit (Art. 6 Abs. 1 lit. f DSGVO): Die IP hilft, Scans und Angriffe
  zu erkennen und vor PHP zu sperren (fail2ban, CrowdSec). Sie steht nur in der Meldung und wird
  nur verschlüsselt bis zum Versand der Sammelmail im Cache gehalten (Ablauf spätestens 3 Tage nach
  dem Tag), keine Datenbank, keine eigene Datei. Telegram ist ein Drittanbieter außerhalb der EU; wer das
  nicht will, schickt 404/403 nur per Mail (`alerts.kanaele`) oder kürzt die IP mit
  `ALERTS_IP_KUERZEN=true`.

### Fallstricke bei der Erfassung

- **Exception-Fingerabdruck:** Er enthält Klasse, Datei und Zeile, aber nicht die Meldung.
  Verschiebt ein Deployment die Zeile, gilt das als neue Störung und löst erneut eine Meldung aus.
- **Exception zusätzlich auf `critical` geloggt:** Wird die Exception im Log-Kontext als `exception`
  übergeben (`Log::critical('…', ['exception' => $e])`), nutzt der Log-Kanal denselben Fingerabdruck
  wie die Exception-Erfassung. Es entsteht nur **eine** Meldung, unabhängig von der Reihenfolge.
- **Log ohne `alert_key`:** Der Fingerabdruck entsteht aus dem Meldungstext, wobei jede Ziffernfolge
  vorher durch `#` ersetzt wird. „Import 17 abgebrochen“ und „Import 18 abgebrochen“ ergeben also
  dieselbe Meldung. Andere variable Werte (Namen, Hex-IDs, UUIDs, Dateinamen) werden nicht normalisiert
  und erzeugen je eigene Meldungen. Für wiederkehrende Fehler mit solchen Werten `alert_key` setzen.
- **Ungültiger `alert_key`:** Entspricht der Schlüssel nicht dem Format (siehe unten), wird eine Warnung
  geloggt und der Fingerabdruck wie ohne Schlüssel abgeleitet.
- **Dringender 404 je Pfad:** Jeder dringende Pfad hat einen eigenen Fingerabdruck und wird wie jede
  Meldung gedrosselt (Sperre, Freigabe-Link).
- **Cache-Ausfall beim Sammeln:** Der 404 fehlt in der Sammelmail, eine Warnung geht ins Log. Scheitert
  der Versand der Sammelmail in allen Kanälen, ist die Sammlung des Tages trotzdem geleert.

## Nutzung aus anderen Packages

Ein Package meldet Störungen ausschließlich über den Port `AlertReporter`. Der Port wird per
Dependency Injection aufgelöst. Kein `new` des Dienstes, keine Facade, keine direkte
Abhängigkeit auf Interna des Alert-Packages.

```php
<?php

declare(strict_types=1);

namespace Vendor\Rechtstexte;

use ITHilbert\Alerts\Contracts\AlertReporter;
use ITHilbert\Alerts\Domain\Meldung;

final class RechtstextLader
{
    public function __construct(private readonly AlertReporter $alerts) {}

    public function lade(string $typ): ?string
    {
        // ... Abruf schlägt fehl und es gibt keinen Fallback ...

        $this->alerts->melde(new Meldung(
            schluessel: 'consentlaw.kein-fallback',
            titel: 'Rechtstext nicht lieferbar',
            fehlertext: 'API antwortete mit HTTP 503',
            details: ['typ' => $typ],
        ));

        return null;
    }
}
```

Die Parameter von `Meldung` sind benannt:

| Parameter | Typ | Pflicht | Bedeutung |
|---|---|---|---|
| `schluessel` | `string` | ja | Fingerabdruck der Störung, siehe Format unten |
| `titel` | `string` | ja | Betreff und Überschrift der Nachricht |
| `fehlertext` | `?string` | nein | Technischer Text. Wird je nach Kanal-Einstellung mitgesendet |
| `details` | `array<string, scalar\|null>` | nein | Zusatzfelder, z.B. `['typ' => 'impressum']` |

**Schlüsselformat:** `/^[a-z0-9][a-z0-9._-]{0,99}$/`. Empfohlen ist `<paket>.<ursache>`, z.B.
`consentlaw.kein-fallback`. Der Schlüssel muss fest und sprechend sein, nicht aus Werten
zusammengesetzt. Ein ungültiger Schlüssel wirft `ITHilbert\Alerts\Exceptions\UngueltigerSchluessel`
(eine `\DomainException`) schon beim Erzeugen von `Meldung`. Das ist ein Entwicklungsfehler
und sollte in den Tests des Packages auffallen.

`melde()` wirft keine Exception wegen Versandfehlern. Ein Package darf den Aufruf deshalb
ohne eigenes try/catch verwenden.

Das Package ist eine Pflicht-Abhängigkeit für jedes Package, das den Port nutzt. Ohne
installiertes `ithilbert/alerts` schlägt die DI-Auflösung fehl.

## Drosselung und Freigabe

### Sperre

- Die erste Störung eines Fingerabdrucks wird sofort gemeldet. Danach ist dieser Fingerabdruck
  für `ALERTS_SPERRE_STUNDEN` (Standard 24 h) gesperrt.
- Weitere Auftreten innerhalb der Sperre werden nur gezählt und nicht verschickt.
- Nach Ablauf der Sperre kommt die nächste Störung als Sammelmeldung mit dem Hinweis
  „X× seit letzter Meldung“.
- Die Sperre gilt auch dann, wenn der Versand fehlschlägt. Ein Fehlschlag soll keine
  Meldungsflut auslösen.
- Die Sperre liegt im Cache (`ALERTS_CACHE_STORE`), nicht in der Datenbank. Meldungen funktionieren
  so auch bei ausgefallener Datenbank.

**Cache-Ausfall:** Ist der Cache nicht erreichbar (z.B. `database`-Store bei gestoppter Datenbank),
greift eine Ersatz-Sperre im Dateisystem unter `storage/framework/alerts-drosselung` (änderbar
über `ALERTS_ERSATZ_PFAD`). Sperre und Sammelmeldung „X× seit letzter Meldung“ funktionieren dann
weiter, der Ausfall wird auf `warning` geloggt. Bei gesundem Cache wird das Verzeichnis nicht
angelegt. `alerts:reset` hebt auch Sperren der Ersatz-Sperre auf.

**Fallstrick:** Ist auch die Ersatz-Sperre nicht beschreibbar, wird die Meldung ohne Sperre
verschickt und auf `warning` geloggt. Eine Meldung geht nie verloren, eine Flut ist dann aber
möglich. Die 404-Tagessammlung hat keinen Ersatz (siehe „404-Sammelmail“). Kommt der Cache zurück, solange die Ersatz-Sperre noch
läuft, kann eine weitere Meldung durchgehen.

### Freigabe per Befehl

```bash
# Eine bestimmte Sperre aufheben (Sperre und Zähler)
php artisan alerts:reset consentlaw.kein-fallback

# Alle Sperren aufheben
php artisan alerts:reset --all
```

- Das nächste Auftreten nach einem Reset wird sofort gemeldet.
- Ist der Fingerabdruck unbekannt, gibt der Befehl einen Hinweis aus und endet mit Exit-Code `1`.
- Ohne Fingerabdruck und ohne `--all` endet der Befehl ebenfalls mit Exit-Code `1`.

### Freigabe per Link

Jede Mail, jede Telegram- und ntfy-Nachricht und jeder Postfach-Eintrag enthält einen signierten Link:

```
https://<APP_URL>/alerts/freigabe/<fingerabdruck>?expires=…&signature=…
```

Der Link ist standardmäßig 7 Tage gültig (`ALERTS_FREIGABE_TAGE`).

- **GET** öffnet nur eine Bestätigungsseite. Die Sperre bleibt bestehen.
- **POST** mit CSRF-Token gibt die Sperre frei. Erst dieser Schritt ändert etwas.
- Ungültige oder abgelaufene Signatur liefert HTTP 403.
- Die Route ist gedrosselt auf 6 Anfragen pro Minute.

**Warum zweistufig:** Mail-Scanner, Link-Vorschauen und Messenger rufen Links automatisch per
GET auf. Eine Freigabe per GET würde Sperren ungewollt lösen, bevor jemand den Fehler gesehen hat.

**Fallstrick:** Der Link ist die Berechtigung. Wer ihn besitzt, kann die Sperre innerhalb der
Gültigkeit ohne Anmeldung aufheben. Deshalb nur an eigene Empfänger senden.

Die Bestätigungsseite und die Erfolgsseite laden keine externen Assets, Schriften oder Skripte
(DSGVO).

## Versand und Nachversand

**Web-Anfrage:** Der Besucher bekommt zuerst seine Antwort, danach laufen Sperre und Versand. Das
gilt für alle Quellen. Zeitpunkt und Adresse in der Meldung stammen vom Vorfall. Endet die Anfrage
mit `exit` oder einem fatalen Fehler, verschickt das Package am Ende des PHP-Prozesses.

- Der PHP-Prozess bleibt bis zum Ende des Versands belegt. Dauert er regelmäßig lange, liegt das am
  Mailserver; ein `timeout` am SMTP-Mailer in `config/mail.php` begrenzt es. Nicht unter 15 Sekunden setzen: Manche
  Mailserver antworten beim ersten Kontakt erst nach rund 10 Sekunden.
- Die Antwort ist vorher vollständig beim Besucher, wenn PHP über FPM, FrankenPHP oder LiteSpeed läuft. Bei
  `mod_php` kann die Verbindung bis zum Ende des Versands offen bleiben.

**Nachversand:** Scheitern alle Kanäle, legt das Package die Meldung verschlüsselt im Cache-Store
der Drosselung ab. Sie geht mit dem ursprünglichen Zeitpunkt raus:

- alle 5 Minuten über den Scheduler (`php artisan alerts:nachversand`, startet nur, wenn etwas
  fällig ist) und
- nach der nächsten erfolgreich verschickten Meldung, also auch ohne Cron.

Scheitert auch der Nachversand, wartet die Meldung 10, 20, 40 Minuten und so weiter, höchstens
6 Stunden, und hält jüngere nicht auf. Nimmt der Mailserver an, antwortet aber erst nach dem
`timeout`, kann eine Meldung mehrfach ankommen.

Abgelegt bleiben höchstens 50 Meldungen, jede höchstens 3 Tage ab dem Vorfall. Kommt eine Meldung
über mindestens einen Kanal an, gilt sie als zugestellt. `php artisan cache:clear` löscht auch
Abgelegtes. Bricht der PHP-Prozess mitten im Versand ab, ist diese eine Meldung verloren. Ist beim
Nachversand kein Kanal mehr eingerichtet, entfällt das Abgelegte.

Ist das Laravel-Log nicht beschreibbar (z. B. Platte voll), gehen Meldungen trotzdem raus; die
Warnungen des Packages stehen dann im Fehlerlog von PHP.

## Fehlertext je Kanal und Datenschutz

Der Fehlertext ist die technische Meldung einer Exception oder der Parameter `fehlertext` aus
`Meldung`. Ob er mitgesendet wird, legt jeder Kanal für sich fest:

| Kanal | Variable | Standard | Begründung |
|---|---|---|---|
| Mail | `ALERTS_MAIL_FEHLERTEXT` | `true` | Die Mail geht nur an die eigenen Adressen. Der Text hilft bei der Fehlersuche. |
| Telegram | `ALERTS_TELEGRAM_FEHLERTEXT` | `false` | Telegram ist ein Drittanbieter außerhalb der EU. Fehlertexte können personenbezogene Daten enthalten. |
| ntfy | `ALERTS_NTFY_FEHLERTEXT` | `false` | Privacy by Default wie bei Telegram. Der Push geht an den eigenen ntfy-Server, der Text kann trotzdem personenbezogene Daten enthalten. |
| Postfach (`datenbank`) | `ALERTS_DATENBANK_FEHLERTEXT` | `false` | Der Eintrag liegt in der eigenen Datenbank und wird nur über den Port oder die Token-Route abgeholt. |

IP und User-Agent in 404-/403-Meldungen hängen nicht an diesem Schalter, sondern an
`ALERTS_IP_KUERZEN` (siehe „Was wird erfasst“).

Der Ort (Datei und Zeile) bei Exceptions erscheint unabhängig davon immer.

Datenschutz-Hinweise:

- Es werden keine Nutzerdaten, keine Secrets und kein Bot-Token gesendet. Der Token wird
  auch im Log nicht ausgegeben.
- Fehlertexte von Exceptions können Werte enthalten, z.B. E-Mail-Adressen oder IDs. Mit
  `ALERTS_TELEGRAM_FEHLERTEXT=true` übernimmt der Betreiber die Verantwortung dafür, dass diese
  Daten an Telegram übertragen werden dürfen.
- `details` in `Meldung` landen unverändert in Mail und Telegram. Dort keine personenbezogenen
  Daten übergeben.
- Die URL in der Nachricht enthält keinen Query-String. An Telegram geht bei Exceptions, Logs, 403
  und Meldungen über den Port statt der Parameterwerte das Routen-Muster, z.B. `/kunden/{kunde}`; ohne
  gefundene Route fehlt die Zeile. Die volle Adresse steht nur in der Mail.

## Vorlagen überschreiben

Die Vorlagen für Mail, Telegram und Push (ntfy und Postfach, Vorlage `push/alert`) sowie die Freigabe-Seiten lassen sich veröffentlichen:

```bash
php artisan vendor:publish --tag=alerts-views
```

Die Kopien liegen danach unter `resources/views/vendor/alerts/` und haben Vorrang vor dem Package.
Die Vorlagen erhalten die Variablen `$alert` und `$mitFehlertext`.

Die Telegram-Vorlage wird als Klartext gesendet, ohne HTML- oder Markdown-Auszeichnung.

## Tests

Das Package testet gegen eine echte Laravel-Anwendung (Orchestra Testbench):

```bash
composer install
vendor/bin/phpunit
```

`phpunit.xml` setzt SQLite `:memory:` fest, es wird keine Projekt-Datenbank gebraucht. Im Workspace
`packages_dev` aus dem Host-Ordner: `php vendor/bin/phpunit -c packages/alerts/phpunit.xml`.

## Hinweise

- **Kein Queue-Worker nötig.** Der Versand läuft im selben PHP-Prozess. Der Grund: Fällt der
  Worker aus, bliebe sonst genau die Meldung aus, die den Ausfall anzeigen soll. In einer
  Web-Anfrage wird erst nach der Antwort verschickt (siehe „Versand und Nachversand“), in Befehl,
  Scheduler und Queue-Worker sofort. Telegram und ntfy haben einen knappen Timeout (5 s).
- Die Abschaltung über `ALERTS_ENABLED=false` wirkt auf Erfassung und Versand.
- Eigene Kanäle (z.B. Slack) sind nicht enthalten. Sie lassen sich später als zusätzliche
  Notification-Kanäle ergänzen, ohne den Port zu ändern.
