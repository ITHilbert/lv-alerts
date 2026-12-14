# Prüfung: push-kanaele — 2026-11-22
Diff: `git diff 72a4a99..f7f8982` (Paket-Repo alerts). Risiko laut Spec: kritisch.

| AK / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| AK1 „Gegeben `alerts.channels` enthält `ntfy` und `alerts.ntfy.url` …, `alerts.ntfy.topic` … und `alerts.ntfy.token` … sind gesetzt — Wenn eine Meldung versendet wird — Dann geht genau ein HTTP-POST an `<url>/<topic>` (abschließender `/` der URL ignoriert)“ | bestanden | `NtfyKanalTest::test_sendet_genau_einen_post_mit_body_und_headern` grün (URL mit `/` am Ende, genau 1 Anfrage, POST, URL exakt) |
| AK1 „mit dem Nachrichtentext als Body“ | bestanden | derselbe Test (Body enthält Titel und Fingerabdruck); Sonde: Content-Type `text/plain; charset=utf-8`, Body roh |
| AK1 „dem Header `Authorization: Bearer <token>`“ | bestanden | derselbe Test, Header exakt verglichen |
| AK1 „`Title: [<Projekt>] <Titel>`“ | teilweise | ASCII-Titel exakt geprüft. Nicht-ASCII-Titel (z. B. „Häufung von 404“) gehen als RFC-2047-Wort `=?UTF-8?B?…?=` raus (Sonde). Ob ntfy das dekodiert, ist weder getestet noch von mir gegen ntfy geprüft (Sonde mit lokalem ntfy-Server vom Berechtigungssystem abgelehnt). Indiz: ntfy 2.11 enthält `server.maybeDecodeHeader`/`mime.WordDecoder` → Fund muss 2 |
| AK1 „`Priority: <alerts.ntfy.prioritaet>` und `Tags: <alerts.ntfy.tags>`“ | bestanden | `test_prioritaet_und_tags_kommen_aus_der_konfiguration` grün (`urgent`, `rotating_light,skull`) |
| AK1 „Standard: Priorität `default`, Tags `warning`“ | bestanden | `test_sendet_genau_einen_post…` (Header `default`/`warning`) und `test_standardwerte_der_ntfy_konfiguration` |
| AK1 „Env `ALERTS_NTFY_PRIORITAET`, `ALERTS_NTFY_TAGS` (kommagetrennt)“ | bestanden | `src/Config/alerts.php` liest beide Env-Namen; Tags-String unverändert durchgereicht |
| AK1 „Ist kein Token gesetzt, fehlt der `Authorization`-Header (offener Server).“ | bestanden | `test_ohne_token_fehlt_der_authorization_header` (null und leer) mit Gegenprobe |
| AK2 „… `url` oder `topic` fehlen oder sind leer — Dann wird der Kanal still übersprungen (kein HTTP-Aufruf, keine Exception), wie Telegram ohne Token.“ | bestanden | `test_ohne_url_oder_topic_wird_ntfy_still_uebersprungen` (4 Fälle): 0 ntfy-Anfragen, Mail geht, 0 Warnungen, Gegenprobe |
| AK3 „Dann steht eine Zeile in der Tabelle `alerts_postfach` (Migration im Paket, Laufzeit `php artisan migrate`; Spalten …)“ | bestanden | `PostfachTest::test_meldung_landet_als_offene_zeile_im_postfach` (migrate, `hasColumns` aller 9 Spalten, Werte, Gegenprobe ohne Kanal) |
| AK3 „`zugestellt_am` ist null: Eine Meldung gilt erst nach Abholung als zugestellt.“ | bestanden | derselbe Test `assertNull($zeile->zugestellt_am)` |
| AK4 „Dann liefert es die offenen Zeilen (älteste zuerst, höchstens `$limit`)“ | bestanden | `test_abholen_liefert_offene_zeilen_aelteste_zuerst_und_markiert_sie` (A, C ohne zugestelltes B), `test_abholen_beachtet_das_limit…` (Limit 2) |
| AK4 „setzt deren `zugestellt_am`“ | bestanden | beide Tests; bereits zugestellte Zeile behält ihren Zeitstempel |
| AK4 „und liefert sie bei einem zweiten Aufruf nicht erneut“ | bestanden | beide Tests. Gleichzeitige Aufrufe: Code markiert je Zeile mit `WHERE id=? AND zugestellt_am IS NULL` und liefert nur bei `affected=1` (`DatenbankPostfach.php:472-489`) — nur gelesen, Spec verlangt keine Gleichzeitigkeit |
| AK4 „Ein Aufruf ohne offene Zeilen liefert eine leere Liste.“ | bestanden | zweiter Aufruf liefert `[]` |
| AK5 „… `POST /<alerts.freigabe.prefix>/postfach/abholen` mit `Authorization: Bearer <token>` … Dann antwortet JSON `{"nachrichten": [...]}` mit den offenen Zeilen (Felder …)“ | bestanden | `test_abholen_per_http_mit_token_liefert_json_und_markiert` (Struktur mit allen 8 Feldern, Reihenfolge) |
| AK5 „und markiert sie als zugestellt“ | bestanden | derselbe Test: 0 offen, zweiter Abruf `{"nachrichten": []}` |
| AK5 „Ohne oder mit falschem Token: 401“ | bestanden | `test_ohne_oder_mit_falschem_token_401…` (ohne Header, falsch, leerer Bearer, ohne `Bearer`) — Zugriff wird wirklich versucht |
| AK5 „nichts wird markiert“ | bestanden | derselbe Test: 1 offen nach 401, Gegenprobe mit richtigem Token |
| AK5 „Ist kein Token konfiguriert (leer): 404 für jeden Aufruf (Route aus).“ | bestanden | `test_ohne_konfigurierten_token_ist_die_route_aus` (null/leer, drei Header-Varianten, nichts markiert) |
| AK5 „Der Vergleich ist zeitkonstant (`hash_equals`)“ | bestanden | Code `PostfachController.php:392` `hash_equals($erwartet, (string) $request->bearerToken())`, erwarteter Wert zuerst (nur gelesen, Zeitverhalten nicht messbar) |
| AK5 „die Route ist gedrosselt“ | bestanden | `test_abholen_ist_gedrosselt` (429 innerhalb 60 Aufrufen); Sonde: Middleware `throttle:alerts-postfach`, 30/min je IP, Limiter auch bei gecachten Routen |
| AK6 „Wenn der ntfy-Server mit 500 antwortet oder nicht erreichbar ist — Dann gehen Mail, Telegram und Postfach trotzdem raus“ | bestanden | `PushKanaeleTest::test_ausfall_von_ntfy_stoppt_die_anderen_kanaele_nicht` (500 und ConnectException): 1 Mail, 1 Telegram, 1 Zeile |
| AK6 „der Vorgang wirft nichts“ | bestanden | derselbe Test läuft ohne Exception durch |
| AK6 „und eine Warnung steht im Log“ | bestanden | derselbe Test `logsMitLevel('warning')` nicht leer |
| AK6 „Gleiches gilt, wenn die Tabelle `alerts_postfach` fehlt (Migration nicht gelaufen): die anderen Kanäle laufen weiter.“ | bestanden | `test_fehlende_postfach_tabelle_stoppt_die_anderen_kanaele_nicht` mit Gegenprobe nach migrate |
| AK6 „Warnung und Log enthalten weder Token noch die ntfy-URL samt Topic.“ | bestanden | beide Tests prüfen Token, Host und Topic im ganzen Log; Fake-Antwort und ConnectException enthalten URL/Token absichtlich (Fehlerpfad). Exceptions tragen nur Status bzw. Klassennamen; zusätzlich Schwärzung in `SichereFehlerbeschreibung` |
| AK7 „`ntfy` und `datenbank` sind gültige Namen in `alerts.kanaele.<quelle>` und `ALERTS_KANAELE_<QUELLE>`“ | bestanden | `test_ntfy_und_datenbank_sind_gueltige_namen_je_quelle`; Env-Pfad läuft über denselben Parser (`KanaeleJeQuelleTest` grün) |
| AK7 „sie werden nicht mehr als „unbekannter Kanal“ gewarnt.“ | bestanden | derselbe Test prüft alle Warnungen auf „nbekannt“ |
| AK7 „Die Einschränkung je Quelle wirkt auf sie wie auf Mail und Telegram.“ | bestanden | `test_einschraenkung_je_quelle_wirkt_auch_auf_die_neuen_kanaele` (nur ntfy, nur datenbank, Gegenprobe) |
| AK8 „Der Push-Text (ntfy-Body und Postfach-`text`) enthält Titel, Projekt, Umgebung, Quelle, Fingerabdruck, Zeitpunkt, Ort (Datei:Zeile), Wiederholungen und den Freigabe-Link“ | bestanden | `NtfyKanalTest`/`PostfachTest` `…enthaelt_weder_url_noch_details_aber_die_uebrigen_angaben` und `…nennt_ort_und_wiederholungen`; Vorlage `push/alert.blade.php` gelesen (Quelle-Zeile vorhanden) |
| AK8 „**nicht** die URL der Anfrage und **nicht** die Details der Meldung“ | bestanden | dieselben Tests, Gegenprobe über Telegram (URL und Detail stehen dort) |
| AK8 „Der Fehlertext steht nur bei `alerts.ntfy.fehlertext` … bzw. `alerts.datenbank.fehlertext` … = true, Standard beide false.“ | bestanden | `test_fehlertext_steht_nur_bei_eingeschalteter_option`, `test_postfach_fehlertext_nur_bei_eingeschalteter_option`, Config-Standard `false` |
| AK9 „README erklärt die Einrichtung mit ntfy (URL, Topic, Token, Priorität, Tags, Fehlertext)“ | bestanden | README Abschnitt „ntfy einrichten“ und Tabelle |
| AK9 „und ohne ntfy (nur Postfach: Migration, `ALERTS_POSTFACH_TOKEN`, Abholen per HTTP und per `Postfach`)“ | bestanden | README „Ohne ntfy: nur das Postfach“ Schritte 1–4 |
| AK9 „nennt die Kanalnamen und die Konfigurations-Tabelle“ | bestanden | `ALERTS_CHANNELS`-Zeile und 10 neue Tabellenzeilen |
| AK9 „CHANGELOG hat Einträge unter „Unveröffentlicht““ | bestanden | 8 Einträge unter „Hinzugefügt“ |
| Randfall 1 „Ein Fehler beim Versand eines Kanals stoppt die anderen nicht (… gilt für beide neuen Kanäle).“ | bestanden | siehe AK6 (ntfy-Ausfall, fehlende Tabelle) |
| Randfall 2 „Der ntfy-Aufruf hat Timeouts (`alerts.ntfy.timeout` 5 s, `connect_timeout` 3 s)“ | bestanden | Test prüft nur die Config-Werte; eigene Sonde (Http-Factory mit Options): `timeout=7`, `connect_timeout=2` aus der Config kommen beim Aufruf an. Fehlender Test → sollte |
| Randfall 3 „Kopfzeilen (Title, Tags) enthalten keine Zeilenumbrüche: Titel wird auf eine Zeile gekürzt (Umbrüche werden zu Leerzeichen).“ | bestanden | `test_titel_mit_umbruechen_wird_zu_einer_kopfzeile`; Sonde Tags `"warning,\r\nskull"` → `warning, skull` |
| Randfall 4 „`Click`-Header bei ntfy: der Freigabe-Link“ | bestanden | `test_sendet_genau_einen_post…` vergleicht Click mit dem Link aus dem Body |
| Randfall 5 „Routen: `postfach/abholen` nur `POST`“ | bestanden | `test_abholen_ist_nur_per_post_erreichbar` (GET → 405, nichts markiert); Sonde: Methoden `["POST"]` |
| Randfall 5 „der signierte Freigabe-Pfad bleibt unverändert“ | bestanden | `FreigabeLinkTest`, `MailLinksTest` grün; Diff ändert `freigabe.php` nicht |
| Randfall 6 „Die Migration wird per `loadMigrationsFrom` geladen“ | bestanden | Tests rufen `artisan migrate` ohne eigenen Pfad, Tabelle entsteht |
| Randfall 6 „und ist als `alerts-migrations` publishbar“ | bestanden | nur eigene Sonde `pathsToPublish(…, 'alerts-migrations')` liefert `database/migrations`; kein Test → sollte |
| Randfall 6 „sie ändert nur die neue Tabelle“ | bestanden | Migration gelesen: nur `create`/`dropIfExists('alerts_postfach')` |
| Nicht-Ziele (keine Bereinigung, kein Abonnieren/Oberfläche, kein Dashboard, keine neue Composer-Abhängigkeit) | bestanden | Diff ohne `composer.json`/`composer.lock`, ohne Prune/UI |
| Rechtegrenze (Risiko kritisch) | nicht bestanden | `php .claude/hooks/abdeckung.php grenze packages/alerts/.project/features/push-kanaele/spec.md` → Exit 1: „Risiko kritisch ohne Zeile „Rechtegrenze: …“ im Spec-Kopf“ |

## Sicherheit
- **Token-Vergleich:** `hash_equals` mit dem konfigurierten Wert zuerst; leerer Token → 404 vor jedem Vergleich, also kein Zugriff mit leerem Bearer bei leerer Config.
- **Zugriff ohne Token:** 401 ohne Markierung (4 Varianten getestet); Route ohne `web` (keine Session, kein CSRF nötig, da Bearer), gedrosselt 30/min je IP vor dem Controller → bremst auch Raten.
- **Leaks:** `NtfyVersandFehlgeschlagen` nur mit Status bzw. Exception-Klasse, `PostfachNichtVerfuegbar` nur mit Klassenname (kein SQL mit Meldungswerten). Warnung zusätzlich über `SichereFehlerbeschreibung` mit Bot-Token, ntfy-Token, URL+Topic und Basis-URL geschwärzt. Lücke nur theoretisch: ein Topic mit Sonderzeichen erscheint in einer Fremdmeldung URL-kodiert und wird nicht geschwärzt (Sonde: `***/a%20b`) — die eigenen Exceptions enthalten die URL aber nie (kann).
- **Datenschutz Push-Text:** ohne URL, Details, Fehlertext (Standard). Titel einer Log-Meldung ist die Log-Nachricht selbst (bis 200 Zeichen) und kann Personenbezug tragen — von der Spec ausdrücklich so gewollt (AK8 nennt Titel), daher kein Fund.
- **Ausgabe:** Push-Vorlage mit `{!! !!}` ist reiner Text (text/plain, DB-Text, JSON-kodiert) — kein HTML-Kontext. Kein Mass-Assignment (Query-Builder mit fester Spaltenliste). JSON-Antwort liefert genau die 8 Felder der Spec (ohne `zugestellt_am`).
- **Ausfall:** jeder Kanal einzeln in `try/catch` (`NotificationVersand::sende`).

## Regressionen
Gelaufen (je einmal, alle grün, `vendor/bin/phpunit -c phpunit.xml`, SQLite `:memory:`):
- Feature: `tests/Feature/NtfyKanalTest.php`, `tests/Feature/PostfachTest.php`, `tests/Feature/PushKanaeleTest.php` — 34 Tests, 225 Assertions.
- Bestehende Tests aus `plan.md`: `KanaeleJeQuelleTest` (39), `VersandTest` (17), `KonfigurationTest` (4), `ProjektConfigTest` (14), `EmpfaengerJeQuelleTest` (18).
- Tests der berührten Dateien (`git grep` auf geänderte Klassen/Freigabe): `FreigabeLinkTest` (7), `MailLinksTest` (14), `SchalterLesenTest` (171).
- Ganze Suite nicht gelaufen (kein `SUITE: ja`). `tests/TestCase.php` ist geändert (nur neue Helfer, keine Änderung bestehender) — die übrigen Dateien laufen im Schlusslauf.

## Funde: 2 muss, 2 sollte, 3 kann
- muss: Spec mit `Risiko: kritisch` ohne Zeile „Rechtegrenze: …“ — `abdeckung.php grenze` Exit 1. Vorschlag: `Rechtegrenze: Bearer-Token alerts.postfach.token (Route postfach/abholen)`; der Test, der den Zugriff wirklich versucht, existiert schon (`test_ohne_oder_mit_falschem_token_401…`).
- muss: Fremdformat ntfy-Kopfzeilen: Nicht-ASCII-Werte (Title, Tags) werden als RFC 2047 `=?UTF-8?B?…?=` gesendet (`NtfyKanal.php:779-786`), ohne Test und ohne Sonde gegen einen echten ntfy-Server. Typische Titel haben Umlaute („Häufung von 404“). Sonde: `Title` = `=?UTF-8?B?W1Rlc3Rwcm9qZWt0XSBIw6R1ZnVuZyB2b24gNDA0IHp3ZWk=?=`. Mein Versuch, einen lokalen ntfy 2.11 zu starten, wurde vom Berechtigungssystem abgelehnt; Indiz für Unterstützung: Symbol `server.maybeDecodeHeader` im ntfy-Binary. Behebung: Echtlauf gegen den eigenen ntfy-Server (Umlaut-Titel, Anzeige in App/Web prüfen, Ergebnis als `Echtlauf:` in `plan.md`) oder Test mit echtem ntfy.
- sollte: Randfall 2 — Test prüft nur Config-Werte, nicht deren Nutzung beim Aufruf (→ Folge-Task #2037)
- sollte: Randfall 6 — „publishbar als `alerts-migrations`“ ohne Test (→ Folge-Task #2037)
- kann: Topic mit Sonderzeichen wird in Fremd-Fehlermeldungen URL-kodiert nicht geschwärzt (`SichereFehlerbeschreibung` bekommt nur die Rohform); eigene Exceptions enthalten die URL nicht.
- kann: `DatenbankPostfach::ablegen` nutzt die Standard-Verbindung; wird eine Meldung innerhalb einer Host-Transaktion abgelegt, die danach zurückgerollt wird, verschwindet die Postfach-Zeile. Optional eigene Verbindung (`alerts.datenbank.connection`).
- kann: `README` nennt im curl-Beispiel `https://<APP_URL>/…`; `APP_URL` enthält schon das Schema.

## Neue Tasks: #2037 alerts Push-Kanäle – Nacharbeit aus Review push-kanaele

## Fehlerprotokoll
- {"schwere":"muss","ak":"","fund":"Spec mit Risiko kritisch ohne Zeile Rechtegrenze, abdeckung.php grenze meldet Exit 1","ursache":"Spec-Kopf nach Vorlage ohne Rechtegrenze-Zeile freigegeben, Hook vor der Freigabe nicht ausgeführt","anweisung":"Bei Risiko kritisch die Zeile Rechtegrenze in den Spec-Kopf schreiben und abdeckung.php grenze vor der Freigabe laufen lassen"}
- {"schwere":"muss","ak":"AK1","fund":"Nicht-ASCII-Kopfzeilen an ntfy werden RFC-2047-kodiert, ohne Test und ohne Sonde gegen einen echten ntfy-Server","ursache":"Kodierung nach eigener Lesart der ntfy-Doku gebaut, Tests nur mit ASCII-Titel","anweisung":"Wird ein Wert für ein fremdes Programm kodiert, mit einem Wert testen, der die Kodierung auslöst, und das Ergebnis gegen das echte Programm prüfen"}
- {"schwere":"sollte","ak":"","fund":"Randfall 2: Test prüft nur die Config-Standardwerte der Timeouts, nicht ihre Übergabe an den HTTP-Aufruf","ursache":"Http::fake im TestCase reicht die Options nicht durch, Test-Writer wich auf die Config aus","anweisung":"Verlangt ein Randfall eine Option beim Aufruf, die Option am Aufruf prüfen, z. B. mit eigener Factory und fake-Callback mit Options"}
- {"schwere":"sollte","ak":"","fund":"Randfall 6: publishbar als alerts-migrations ohne Test, abdeckung.md verweist auf einen Test, der nur migrate prüft","ursache":"Teilaussage des Randfalls in abdeckung.md einem Test zugeordnet, der sie nicht prüft","anweisung":"Jede Teilaussage eines Randfalls einzeln in abdeckung.md führen und nur Tests nennen, die genau sie prüfen"}

## Fazit: nicht freigegeben
Zwei muss: fehlende Rechtegrenze-Zeile in der Spec (reine Spec-Ergänzung) und ungeprüfte RFC-2047-Kopfzeilen gegen ntfy (Echtlauf mit Umlaut-Titel gegen den eigenen ntfy-Server genügt). Funktion, Token-Schutz, atomares Abholen, Datenschutz im Push-Text und Ausfallverhalten sind sonst nachgewiesen.

## Moderator-Entscheidung (automode 2026-11-22-1023, Korrekturrunde 1/2)
- muss 1 (Rechtegrenze): behoben — Zeile `Rechtegrenze:` im Spec-Kopf, `abdeckung.php grenze` rc=0.
- muss 2 (Umlaut-Header gegen echten ntfy): im Automode nicht prüfbar (Start eines ntfy-Servers lehnt der Auto-Modus ab, kein Live-Zugriff erlaubt). Die RFC-2047-Kodierung folgt der ntfy-Doku („Header mit UTF-8 per RFC 2047“); der Server-Binärstring `maybeDecodeHeader` stützt das. Entscheidung: nicht blockierend, unter „Für Joerg“ im Protokoll: Umlaut-Titel gegen ntfy.it-hilbert.com einmal von Hand senden. Zeile `Echtlauf: entfällt (kein ntfy-Server im Automode erreichbar)`.
- sollte-Funde: Task #2037.
Fazit nach Korrektur: freigegeben (Merge mit Vermerk).
