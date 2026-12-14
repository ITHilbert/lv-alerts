<!-- spec-status: ungeprueft -->
# Empfänger und Kanäle je Quelle

## Zweck
Mail-Empfänger und Kanäle lassen sich je Quelle per `.env` setzen, z. B. 404-Meldungen an ein eigenes Postfach; die Adresse steht nicht im Code, sondern in der `.env` der Projekte. Außerdem fängt der Sammel-Standard für 404 langsame Scanner (ein Abruf alle 30–40 s, vba-programmierer.com 11.11.2026: 11 Einzelmails). Eingeführt mit #1295 (1.2.0).

Ergänzt [projekt-config](projekt-config.md) (`alerts.kanaele`) und [grundgeruest](grundgeruest.md) AK13 (`alerts.mail.to`).

## Regeln
- Unbekannte Kanalnamen in `ALERTS_KANAELE_*` werden wie in der Config ignoriert und als Warnung geloggt.
- Hat eine Quelle einen eigenen Empfänger, der Mail-Kanal ist aber für sie nicht erlaubt (`kanaele`), geht keine Mail raus.
- Ist `alerts.mail.to` leer, aber `to_je_quelle.404` gesetzt: 404-Meldungen gehen per Mail an die Quell-Adresse, andere Quellen versenden keine Mail.
- Die Config-Schlüssel mit `404`/`403` sind in PHP Integer-Schlüssel; der Zugriff liest über das Array (wie bei `kanaele`).
- Keine Empfänger je Quelle für Telegram. Kein fest eingetragener Empfänger im Code.
- **Sammel-Standard:** `alerts.erfassung.http_404_sammeln` hat `ab` 1 und `fenster_sekunden` 600 (vorher 5 und 60; ersetzt die Standardwerte der Host-Spec Scanner-Rauschen). Folge: Eine IP mit zwei verschiedenen meldepflichtigen 404 innerhalb von 10 Minuten löst die Sammelmeldung aus; Projekte stellen alte Werte per `ALERTS_HTTP_404_SAMMELN_AB`/`_FENSTER` ein.
- **Gleicher Pfad:** Derselbe Pfad zählt im Fenster jedes Mal. Lädt eine IP dieselbe tote URL erneut, entsteht die Sammelmeldung „2 × 404“; wer das nicht will, stellt `ALERTS_HTTP_404_SAMMELN_AB` höher.

## Akzeptanzkriterien
- **AK1 — Empfänger je Quelle:** Gegeben `alerts.mail.to_je_quelle.404` ist `404@it-hilbert.com` (aus `ALERTS_MAIL_TO_404`) und `alerts.mail.to` ist `admin@example.com` — Wenn eine 404-Meldung versendet wird — Dann geht die Mail nur an `404@it-hilbert.com`. Eine Exception-Meldung geht weiterhin an `admin@example.com`.
- **AK2 — Alle Quellen, mehrere Adressen:** Das Muster gilt für alle fünf Quellen (`exception`, `log`, `meldung`, `404`, `403`) mit den Schlüsseln `ALERTS_MAIL_TO_EXCEPTION`, `ALERTS_MAIL_TO_LOG`, `ALERTS_MAIL_TO_MELDUNG`, `ALERTS_MAIL_TO_404`, `ALERTS_MAIL_TO_403`. Mehrere Adressen werden wie bei `ALERTS_MAIL_TO` kommagetrennt angegeben.
- **AK3 — Ohne Schlüssel wie bisher:** Gegeben der Schlüssel der Quelle ist nicht gesetzt oder leer (auch nur Leerzeichen oder Kommas) — Dann gilt `alerts.mail.to` wie bisher. Ohne einen der neuen Schlüssel verhält sich das Paket unverändert.
- **AK4 — Kanäle je Quelle per .env:** Gegeben `ALERTS_KANAELE_404=mail` — Dann ist `alerts.kanaele.404` gleich `['mail']`, und 404-Meldungen gehen nicht an Telegram. Gleiches Muster für alle fünf Quellen (`ALERTS_KANAELE_EXCEPTION`, `_LOG`, `_MELDUNG`, `_404`, `_403`), Wert kommagetrennt. Ist der Schlüssel nicht gesetzt, fehlt der Eintrag in `alerts.kanaele` (= alle aktiven Kanäle, wie bisher). Ein gesetzter, aber leerer Wert (`ALERTS_KANAELE_404=`) ergibt ebenfalls keinen Eintrag; „kein Versand“ bleibt der leeren Liste in einer veröffentlichten `config/alerts.php` vorbehalten.
- **AK5 — Langsame Scanner:** Gegeben die Standard-Einstellung von `http_404_sammeln` (`ab` 1, `fenster_sekunden` 600) — Wenn eine IP 11 meldepflichtige 404 mit verschiedenen Pfaden im Abstand von 35 s abruft — Dann entstehen höchstens 1 Einzelmeldung und 1 Sammelmeldung „Häufung von 404 (eine Quelle)“.
- **AK6 — Doku:** README nennt `ALERTS_MAIL_TO_<QUELLE>`, `ALERTS_KANAELE_<QUELLE>` und die neuen Standardwerte von `ALERTS_HTTP_404_SAMMELN_AB`/`_FENSTER` in der Konfigurations-Tabelle bzw. im Abschnitt zur Erfassung; CHANGELOG hat Einträge unter „Unveröffentlicht“. Eine `.env.example` gibt es im Paket nicht.

## Offene Punkte
