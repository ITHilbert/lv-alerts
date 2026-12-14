<!-- spec-status: ungeprueft -->
# Drosselung mit Ersatz-Sperre bei Cache-Ausfall

## Zweck
Fällt der Cache-Store der Drosselung aus (z. B. `CACHE_STORE=database` und die Datenbank ist gestoppt), greifen Sperre (AK8) und Sammelmeldung (AK9 aus [grundgeruest](grundgeruest.md)) weiter. Ohne Ersatz ging jede Ausnahme einzeln raus (13.12.2026: 98 Mails „QueryException … Connection refused“ in 4 Minuten aus consentlaw). Eingeführt mit #3342.

## Regeln
- Store kommt zurück, während die Ersatz-Sperre noch läuft: Der gesunde Store kennt die Sperre nicht, es geht höchstens eine weitere Meldung raus. Bewusst hingenommen (kein Abgleich der Sperren und Zähler zwischen Store und Ersatz).
- Mehrere Prozesse (Queue-Worker) gleichzeitig: Der Datei-Cache nutzt `add` mit Dateisperre (FileStore ist LockProvider).
- Keine Ersatz-Zählung für das Sammeln je Quelle (`zaehleImFenster`); siehe AK3.
- Jede Anfrage versucht zuerst den Store (keine Erkennung „Store ist weg“ über mehrere Anfragen hinweg).
- Verhalten von `alerts:reset`, solange der Store selbst noch ausfällt, bleibt unverändert.

## Akzeptanzkriterien
- **AK1 — Ersatz-Sperre:** Gegeben der Cache-Store der Drosselung wirft bei jedem Zugriff (z. B. Datenbank-Verbindung weg), wenn 50 Ausnahmen mit demselben Fingerabdruck gemeldet werden, dann geht höchstens 1 Meldung je Kanal raus.
- **AK2 — Sammelmeldung über die Ersatz-Sperre:** Gegeben der Store ist weiter weg und die Sperre (`ALERTS_SPERRE_STUNDEN`) ist abgelaufen, wenn derselbe Fehler erneut auftritt, dann enthält die neue Meldung „X× seit letzter Meldung“ mit der Zahl der unterdrückten Auftreten.
- **AK3 — entfällt:** Fensterzählung je Quelle (`zaehleImFenster`) bleibt bei Cache-Ausfall wie bisher (Einzelmeldung, AK16 in `404-rauschen`/Scanner-Rauschen); siehe Nicht-Ziele.
- **AK4 — Ort einstellbar:** Die Ersatz-Sperre liegt als Datei-Cache unter `storage/framework/alerts-drosselung`; der Pfad ist über `alerts.drosselung.ersatz_pfad` (`ALERTS_ERSATZ_PFAD`) änderbar.
- **AK5 — Nichts ändert sich bei gesundem Store:** Gegeben der Store funktioniert, dann wird die Ersatz-Sperre nicht beschrieben (bestehende Tests bleiben unverändert grün).
- **AK6 — Letzter Ausweg:** Scheitert auch die Ersatz-Sperre (z. B. Pfad nicht beschreibbar), dann wird wie bisher ohne Sperre gemeldet und eine Warnung geloggt; eine Meldung geht nie verloren.
- **AK7 — Freigabe:** `alerts:reset <fingerabdruck>` und `alerts:reset --all` heben auch Sperren der Ersatz-Sperre auf (soweit erreichbar; ein Fehler dort bricht den Befehl nicht ab). Ein Fingerabdruck gilt als bekannt, wenn der Store oder die Ersatz-Sperre ihn kennt.

## Offene Punkte
- AK3 verweist auf „AK16 in `404-rauschen`/Scanner-Rauschen“ und auf „Nicht-Ziele“: [404-rauschen](404-rauschen.md) hat kein AK16, gemeint ist die Spec Scanner-Rauschen im Host (`packages_dev/.project/specs/features/alerts/scanner-rauschen.md`); die Nicht-Ziele stehen jetzt unter `## Regeln`. Wortlaut des AK bleibt wegen der Tests, Verweis bei der Prüfung klären.
