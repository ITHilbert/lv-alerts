<!-- spec-status: ungeprueft -->
# Projekt-Config und Kanäle je Quelle

## Zweck
Ein Projekt trägt in seiner `config/alerts.php` nur die Schlüssel ein, die vom Paket-Standard abweichen; alle übrigen behalten den Standard, auch neue Paket-Schlüssel (Laravels `mergeConfigFrom` führt sonst nur die oberste Ebene zusammen). Außerdem legt ein Projekt fest, über welche Kanäle Meldungen welcher Quelle gehen (User 2026-10-26).

Ergänzt die Konfiguration aus [grundgeruest](grundgeruest.md) und [404-rauschen](404-rauschen.md); per `.env` siehe [empfaenger-je-quelle](empfaenger-je-quelle.md).

## Regeln
- Groß- und Kleinschreibung sowie Leerzeichen in Kanalnamen (`" Mail "`) zählen nicht.
- Kanal in `alerts.kanaele` gesetzt, aber global nicht aktiv oder nicht eingerichtet (z. B. kein Bot-Token): kein Versand über ihn, keine Warnung.
- `php artisan config:cache`: Die zusammengeführte Config wird gecacht und gilt unverändert.
- Projekt ohne eigene `config/alerts.php`: Verhalten unverändert. Die bestehenden Env-Variablen bleiben gültig.
- Drosselung und Freigabe hängen weiter nur am Fingerabdruck, nicht am Kanal.
- Keine Kanäle je Port-Schlüssel oder Log-Level, keine Ruhezeiten.

## Akzeptanzkriterien
- **AK1 — Teil-Config im Projekt:** Gegeben das Projekt hat eine `config/alerts.php`, die nur einzelne Schlüssel setzt (z. B. nur `erfassung.http_404_ignorieren`) — Dann gelten diese Werte, und alle übrigen Schlüssel behalten den Paket-Standard, auch die im selben Abschnitt (z. B. `erfassung.exceptions`).
- **AK2 — Listen werden ersetzt:** Gegeben ein Wert im Projekt ist eine Liste (z. B. `erfassung.http_404_ignorieren` oder eine Kanalliste aus AK3) — Dann ersetzt sie die Liste des Pakets vollständig; Einträge werden nicht nach Position zusammengeführt. Ausnahme: `erfassung.http_404_dringend` ergänzt den Paket-Standard (Host-Spec `features/alerts/404-sammelmail.md` AK21, #4467).
- **AK3 — Kanäle je Quelle:** Gegeben `alerts.kanaele.<quelle>` ist eine Liste von Kanälen (`mail`, `telegram`) für eine der Quellen `exception`, `log`, `meldung`, `404`, `403` — Wenn ein Alert dieser Quelle verschickt wird — Dann geht er nur über die Kanäle dieser Liste, die zugleich in `alerts.channels` aktiv und eingerichtet sind.
- **AK4 — Standard unverändert:** Gegeben für eine Quelle ist in `alerts.kanaele` nichts gesetzt — Dann geht der Alert wie bisher über alle aktiven Kanäle aus `alerts.channels`.
- **AK5 — Leere Liste:** Gegeben `alerts.kanaele.<quelle>` ist eine leere Liste — Dann wird für diese Quelle über keinen Kanal versendet.
- **AK6 — Unbekannter Kanal:** Gegeben eine Kanalliste enthält einen unbekannten Namen (z. B. `sms`) — Dann wird er ignoriert, die übrigen Kanäle der Liste gelten, und es entsteht eine Log-Warnung (Level `warning`) mit dem Namen.
- **AK7 — Doku:** README beschreibt die Projekt-Config (nur abweichende Schlüssel eintragen, Listen ersetzen) mit einem Beispiel und `alerts.kanaele`; CHANGELOG-Eintrag unter „Unveröffentlicht“.

## Offene Punkte
