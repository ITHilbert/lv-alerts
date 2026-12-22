<!-- spec-status: ungeprueft -->
# Push-Kanäle ntfy und Postfach

Risiko: kritisch (neue Migration, neue Route, Token)

Rechtegrenze: Bearer-Token `alerts.postfach.token` (Route `postfach/abholen`); ohne Token 404, falsches Token 401

## Zweck
Neben `mail` und `telegram` meldet das Paket per Push über einen selbst betriebenen ntfy-Server und über ein Postfach in der Datenbank (ohne Dienst), mehrere Kanäle parallel, ohne Personenbezug (Regel #1633). Eingeführt mit #2036 (1.3.0). Der Standard von `alerts.channels` bleibt `mail,telegram`: Ohne neue Einstellung verhält sich das Paket unverändert.

Ergänzt AK13 der Spec [grundgeruest](grundgeruest.md) und die Kanäle je Quelle aus [projekt-config](projekt-config.md) und [empfaenger-je-quelle](empfaenger-je-quelle.md).

## Daten
- [Postfach-Nachricht](../domain/postfach-nachricht.md)

## Regeln
- Ein Fehler beim Versand eines Kanals stoppt die anderen nicht (gilt für beide neuen Kanäle).
- Der ntfy-Aufruf hat Timeouts (`alerts.ntfy.timeout` 5 s, `connect_timeout` 3 s), weil der Versand synchron ist.
- Kopfzeilen (Title, Tags) enthalten keine Zeilenumbrüche: Titel wird auf eine Zeile gekürzt (Umbrüche werden zu Leerzeichen).
- `Click`-Header bei ntfy: der Freigabe-Link, damit ein Tipp auf die Push-Nachricht die Freigabe-Seite öffnet.
- Routen: `postfach/abholen` nur `POST`; der signierte Freigabe-Pfad bleibt unverändert.
- Die Migration wird per `loadMigrationsFrom` geladen und ist als `alerts-migrations` publishbar; sie ändert nur die neue Tabelle.
- ntfy über einen eigenen schlanken Adapter auf Laravels HTTP-Client (Muster des Telegram-Adapters, Fremd-Exceptions übersetzt, Token nie im Log), keine Composer-Abhängigkeit.
- Abholen per HTTP und über den Anwendungsfall `Postfach`; das Paket hat keinen MCP-Server, ein MCP-Tool der Host-Anwendung nutzt `Postfach` direkt.
- Der Fingerabdruck einer 404 enthält den URL-Pfad, der einer 403 das Routen-Muster (Pfad jeweils gehasht angehängt) und steht im Push-Text; er gilt als Kennung, nicht als „URL der Anfrage“ (AK8).
- Keine Bereinigung alter Postfach-Zeilen, kein Abonnieren auf Paketseite, keine eigene Oberfläche.

## Akzeptanzkriterien
- **AK1 — Kanal ntfy:** Gegeben `alerts.channels` enthält `ntfy` und `alerts.ntfy.url` (`ALERTS_NTFY_URL`), `alerts.ntfy.topic` (`ALERTS_NTFY_TOPIC`) und `alerts.ntfy.token` (`ALERTS_NTFY_TOKEN`) sind gesetzt — Wenn eine Meldung versendet wird — Dann geht genau ein HTTP-POST an `<url>/<topic>` (abschließender `/` der URL ignoriert) mit dem Nachrichtentext als Body, dem Header `Authorization: Bearer <token>`, `Title: [<Projekt>] <Titel>`, `Priority: <alerts.ntfy.prioritaet>` und `Tags: <alerts.ntfy.tags>`. Standard: Priorität `default`, Tags `warning`; Env `ALERTS_NTFY_PRIORITAET`, `ALERTS_NTFY_TAGS` (kommagetrennt). Ist kein Token gesetzt, fehlt der `Authorization`-Header (offener Server).
- **AK2 — ntfy nur eingerichtet:** Gegeben `ntfy` ist in `channels`, aber `url` oder `topic` fehlen oder sind leer — Dann wird der Kanal still übersprungen (kein HTTP-Aufruf, keine Exception), wie Telegram ohne Token.
- **AK3 — Kanal datenbank:** Gegeben `alerts.channels` enthält `datenbank` — Wenn eine Meldung versendet wird — Dann steht eine Zeile in der Tabelle `alerts_postfach` (Migration im Paket, Laufzeit `php artisan migrate`; Spalten `id`, `projekt`, `umgebung`, `quelle`, `titel`, `text`, `fingerabdruck`, `zugestellt_am` (null), `created_at`). `zugestellt_am` ist null: Eine Meldung gilt erst nach Abholung als zugestellt.
- **AK4 — Postfach abholen (Anwendungsfall):** Gegeben drei Zeilen im Postfach, eine davon schon zugestellt — Wenn `ITHilbert\Alerts\Contracts\Postfach::abholen(int $limit = 50)` aufgerufen wird — Dann liefert es die offenen Zeilen (älteste zuerst, höchstens `$limit`), setzt deren `zugestellt_am` und liefert sie bei einem zweiten Aufruf nicht erneut. Ein Aufruf ohne offene Zeilen liefert eine leere Liste.
- **AK5 — Postfach abholen (HTTP):** Gegeben `alerts.postfach.token` (`ALERTS_POSTFACH_TOKEN`) ist gesetzt — Wenn `POST /<alerts.freigabe.prefix>/postfach/abholen` mit `Authorization: Bearer <token>` aufgerufen wird — Dann antwortet JSON `{"nachrichten": [...]}` mit den offenen Zeilen (Felder `id`, `projekt`, `umgebung`, `quelle`, `titel`, `text`, `fingerabdruck`, `erstellt`) und markiert sie als zugestellt. Ohne oder mit falschem Token: 401, nichts wird markiert. Ist kein Token konfiguriert (leer): 404 für jeden Aufruf (Route aus). Der Vergleich ist zeitkonstant (`hash_equals`), die Route ist gedrosselt.
- **AK6 — Mehrere Kanäle, Ausfälle:** Gegeben `channels` = `mail,telegram,ntfy,datenbank` — Wenn der ntfy-Server mit 500 antwortet oder nicht erreichbar ist — Dann gehen Mail, Telegram und Postfach trotzdem raus, der Vorgang wirft nichts, und eine Warnung steht im Log. Gleiches gilt, wenn die Tabelle `alerts_postfach` fehlt (Migration nicht gelaufen): die anderen Kanäle laufen weiter. Warnung und Log enthalten weder Token noch die ntfy-URL samt Topic.
- **AK7 — Kanäle je Quelle:** `ntfy` und `datenbank` sind gültige Namen in `alerts.kanaele.<quelle>` und `ALERTS_KANAELE_<QUELLE>`; sie werden nicht mehr als „unbekannter Kanal“ gewarnt. Die Einschränkung je Quelle wirkt auf sie wie auf Mail und Telegram.
- **AK8 — Kein Personenbezug:** Der Push-Text (ntfy-Body und Postfach-`text`) enthält Titel, Projekt, Umgebung, Quelle, Fingerabdruck, Zeitpunkt, Ort (Datei:Zeile), Wiederholungen und den Freigabe-Link — **nicht** die URL der Anfrage und **nicht** die Details der Meldung (können IP, Pfad oder Referer enthalten). Der Fehlertext steht nur bei `alerts.ntfy.fehlertext` (`ALERTS_NTFY_FEHLERTEXT`) bzw. `alerts.datenbank.fehlertext` (`ALERTS_DATENBANK_FEHLERTEXT`) = true, Standard beide false.
- **AK9 — Doku:** README erklärt die Einrichtung mit ntfy (URL, Topic, Token, Priorität, Tags, Fehlertext) und ohne ntfy (nur Postfach: Migration, `ALERTS_POSTFACH_TOKEN`, Abholen per HTTP und per `Postfach`), nennt die Kanalnamen und die Konfigurations-Tabelle; CHANGELOG hat Einträge unter „Unveröffentlicht“.

## Offene Punkte
