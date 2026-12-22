<!-- spec-status: ungeprueft -->
# Störungen erfassen und melden (Grundgerüst)

Diskussion: [alerts.md](../../notizen/diskussionen/alerts.md)

## Zweck
Das Paket `ithilbert/alerts` (Namespace `ITHilbert\Alerts`) erfasst in jedem Projekt Störungen und meldet sie per Mail und Telegram (weitere Kanäle: [push-kanaele](push-kanaele.md)). Wiederholungen werden gedrosselt; nach der Behebung gibt der Entwickler die Meldung per Befehl oder signiertem Link wieder frei.

Ergänzt durch [404-rauschen](404-rauschen.md) (AK5), [mail-links](mail-links.md) (AK14), [projekt-config](projekt-config.md), [empfaenger-je-quelle](empfaenger-je-quelle.md), [push-kanaele](push-kanaele.md) (AK13), [drossel-ersatz](drossel-ersatz.md) (AK8, AK9), [versand-nach-antwort](versand-nach-antwort.md) (AK15, AK16).

## Regeln
- Cache nicht erreichbar → Meldung wird ohne Sperre verschickt, Fehler auf `warning` geloggt.
- Datenbank ausgefallen → kein Einfluss, da nur Cache genutzt wird.
- `abort(500)` ohne Exception ist eine `HttpException` und wird nach AK3 nicht gemeldet.
- Parallele Anfragen mit demselben Fehler → Cache-Lock sorgt für genau eine Meldung.
- Exception wird zusätzlich auf `critical` geloggt → nur eine Meldung (gleicher Request, gleicher Fingerabdruck).
- Kein Dashboard bzw. keine Liste aktiver Sperren. (Tägliche Zusammenfassung für 404: ersetzt durch Host-Spec `features/alerts/404-sammelmail.md`, #4450.)

## Akzeptanzkriterien

### Eingänge
- **AK1 — Port:** Gegeben ein Package ruft `AlertReporter::melde()` mit festem Schlüssel (z.B. `consentlaw.kein-fallback`), Titel und Details auf, dann wird eine Meldung mit genau diesem Schlüssel als Fingerabdruck verschickt. Der Port wird per Dependency Injection aufgelöst.
- **AK2 — Unbehandelte Exception:** Gegeben eine Exception wird vom Exception-Handler gemeldet (`report()`), dann wird eine Meldung verschickt. Fingerabdruck: Exception-Klasse + Datei + Zeile (ohne Meldung).
- **AK3 — Nicht meldepflichtige Exceptions:** Exceptions, die Laravel nicht meldet (`dontReport`, z.B. `ValidationException`, `HttpException`), lösen keine Meldung aus.
- **AK4 — Log-Kanal:** Gegeben `Log::critical()`, `Log::alert()` oder `Log::emergency()` wird aufgerufen, dann wird eine Meldung verschickt. `Log::error()` und darunter lösen nichts aus. Ein Kontext-Schlüssel `alert_key` überschreibt den Fingerabdruck.
- **AK5 — 404 intern:** Gegeben eine Antwort hat Status 404 und der Referer gehört zur eigenen Domain (`APP_URL`), dann wird eine Meldung mit der aufgerufenen URL und dem Referer verschickt. Fingerabdruck: URL-Pfad. *Ersetzt durch Host-Spec `features/alerts/404-sammelmail.md` (#4450).*
- **AK6 — 404 extern:** Gegeben Status 404 ohne Referer oder mit fremdem Referer, dann keine Meldung. *Ersetzt durch Host-Spec `features/alerts/404-sammelmail.md` (#4450): 404 gehen in die tägliche Sammelmail, dringende Pfade sofort.*
- **AK7 — 403:** Gegeben Status 403 und ein angemeldeter Nutzer, dann Meldung (ohne Nutzerdaten, nur „angemeldet“). Ohne Anmeldung keine Meldung.

### Drosselung & Freigabe
- **AK8 — Sperre:** Gegeben ein Fingerabdruck wurde gemeldet, dann wird er für `ALERTS_SPERRE_STUNDEN` (Standard 24) nicht erneut verschickt. Wiederholungen werden gezählt.
- **AK9 — Sammelmeldung:** Gegeben die Sperre ist abgelaufen und der Fehler tritt erneut auf, dann enthält die neue Meldung „X× seit letzter Meldung“.
- **AK10 — Reset einzeln:** `php artisan alerts:reset {fingerprint}` hebt die Sperre und den Zähler dieses Fingerabdrucks auf; das nächste Auftreten wird sofort gemeldet. Unbekannter Fingerabdruck → Hinweis, Exit-Code 1.
- **AK11 — Reset alle:** `php artisan alerts:reset --all` hebt alle Sperren auf.
- **AK12 — Freigabe-Link:** Jede Meldung enthält einen signierten, zeitlich begrenzten Link (Standard 7 Tage). GET zeigt eine Bestätigungsseite und gibt **nichts** frei. Erst POST mit CSRF-Token gibt frei. Ungültige oder abgelaufene Signatur → 403. Die Route ist gedrosselt (`throttle`).

### Versand
- **AK13 — Kanäle:** `ALERTS_CHANNELS` (kommagetrennt, `mail`, `telegram`) bestimmt die aktiven Kanäle. Mail an `ALERTS_MAIL_TO` (kommagetrennt), optional über `ALERTS_MAILER`. Telegram an `ALERTS_TELEGRAM_CHAT_ID` mit `ALERTS_TELEGRAM_BOT_TOKEN`. Kanal ohne Konfiguration wird übersprungen.
- **AK14 — Inhalt:** Projektname (`APP_NAME`), Umgebung, URL ohne Query-String, Quelle (Port/Exception/Log/404/403), Titel, Fingerabdruck, Zeitpunkt, Anzahl Wiederholungen, Freigabe-Link. In Telegram gilt für die URL AK20. Ort (Datei:Zeile) immer. Fehlertext pro Kanal schaltbar: `ALERTS_MAIL_FEHLERTEXT` (Standard `true`), `ALERTS_TELEGRAM_FEHLERTEXT` (Standard `false`). Keine Secrets, keine Nutzerdaten.
- **AK15 — Ohne Queue:** Versand läuft im selben Prozess ohne Queue, bei Web-Anfragen nach der Antwort ([versand-nach-antwort](versand-nach-antwort.md)), Telegram mit Timeout ≤ 5 s. *Geändert 2026-12-22 (#4620).*
- **AK16 — Seite bleibt heil:** Schlägt ein Kanal fehl, wird das auf `warning` geloggt (Bot-Token nie im Log), der andere Kanal wird trotzdem bedient, die Sperre bleibt gesetzt, die Anfrage verhält sich wie ohne Meldung. Scheitern alle Kanäle: [versand-nach-antwort](versand-nach-antwort.md) AK5.
- **AK17 — Keine Schleife:** Fehler innerhalb des Alert-Packages lösen keine neue Meldung aus (Wiedereintritts-Schutz).
- **AK18 — Abschaltbar:** `ALERTS_ENABLED=false` → keine Erfassung, kein Versand. Ebenso bei `0`, `off`, `no` (Wertung wie `filter_var(…, FILTER_VALIDATE_BOOL)`), für Erfassung und Versand gleich; `true`, `1`, `on`, `yes` oder nicht gesetzt → aktiv. Dieselbe Wertung gilt für alle Bool-Schalter der Config (`ALERTS_EXCEPTIONS`, `ALERTS_LOG`, `ALERTS_HTTP_404`, `ALERTS_HTTP_403`, `ALERTS_MAIL_FEHLERTEXT`, `ALERTS_TELEGRAM_FEHLERTEXT`). *Ergänzt 2026-10-31 (Dashboard #91).*
- **AK19 — Vorlagen:** Mail- und Telegram-Vorlage per `vendor:publish --tag=alerts-views` überschreibbar. Bestätigungsseite ohne externe Assets (DSGVO).
- **AK20 — Adresse in Telegram ohne Parameterwerte (#4555, #4564):** Gegeben eine Meldung aus Exception, Log, Port oder 403 entsteht in einer Anfrage, deren Route Parameter im Pfad hat — Dann steht in Telegram statt der Adresse das Routen-Muster (`https://<host>/kontaktformular/file/{hash}/{name}/{id}`) und kein Parameterwert. Ohne Parameter steht dort die Adresse wie bisher; ohne gefundene Route steht keine Adresse. Die Domain bleibt, der Freigabe-Link braucht sie. Die Mail nennt weiter die volle Adresse ohne Query-String. Bei 403 ist auch der lesbare Teil des Fingerabdrucks das Muster, damit Telegram, ntfy, Postfach und Freigabe-Link keinen Parameterwert enthalten; der Hash kommt aus dem Pfad, zwei Pfade derselben Route bleiben zwei Meldungen.

## Offene Punkte
- Regel „Cache nicht erreichbar → Meldung wird ohne Sperre verschickt“ ist durch [drossel-ersatz](drossel-ersatz.md) überholt: Heute greift dann die Ersatz-Sperre im Dateisystem, ohne Sperre erst, wenn auch diese scheitert (AK6 dort).
- Regel „Datenbank ausgefallen → kein Einfluss, da nur Cache genutzt wird“ stimmt nicht mehr: Der Cache-Store kann `database` sein (Anlass von #3342), und der Kanal `datenbank` ([push-kanaele](push-kanaele.md)) schreibt in `alerts_postfach`.
- AK13 nennt nur `mail` und `telegram`; die Config erlaubt heute auch `ntfy` und `datenbank` ([push-kanaele](push-kanaele.md) AK7). Kein Widerspruch im Verhalten, nur unvollständige Aufzählung.
