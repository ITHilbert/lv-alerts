<!-- spec-status: ungeprueft -->
# 404-Rauschen unterdrücken

## Zweck
Bots setzen den Referer selbst auf eine URL der eigenen Domain und kommen so durch die Prüfung aus AK5/AK6 von [grundgeruest](grundgeruest.md); jede geratene URL erzeugt einen eigenen Fingerabdruck und damit eine eigene Mail (it-hilbert.com, 23.–26.10.2026: 33 von 34 Alert-Mails). Zwei Regeln unterdrücken dieses Rauschen: Selbstverweise und konfigurierte Pfade. Eine Seite, die selbst 404 liefert, kann nicht auf sich verlinkt haben.

Ergänzt AK5 der Spec [grundgeruest](grundgeruest.md). Hebt das frühere Nicht-Ziel „Filter für 404 bei Umleitungs-Referer – vorerst nicht“ aus [mail-links](mail-links.md) auf (User 2026-10-26).

## Regeln
- Konfiguration `alerts.erfassung.http_404_ignorieren` (Env `ALERTS_HTTP_404_IGNORIEREN`), Standard leere Liste.
- `ALERTS_HTTP_404_IGNORIEREN` nicht gesetzt und leer gesetzt (`''`): beide ergeben die leere Liste, es wird wie bisher gemeldet.
- Muster `*` allein: ignoriert alle 404 mit internem Referer (gewollt, wenn ein Projekt das so konfiguriert).
- 404 ohne Referer oder mit fremdem Referer: bleibt ohne Meldung (AK6 `grundgeruest`), unabhängig von den Mustern.
- 403-Erfassung bleibt von beiden Regeln unberührt.
- Fingerabdruck und Drosselung bleiben unverändert; keine Bot-Erkennung über den User-Agent, keine Tabelle bekannter URLs.

## Akzeptanzkriterien
- **AK1 — Referer gleich angefragter URL:** Gegeben eine Antwort mit Status 404 und ein Referer der eigenen Domain — Wenn der Pfad des Referers dem angefragten Pfad entspricht — Dann wird keine Meldung verschickt. Als gleich gelten Pfade, die sich nur in Groß- und Kleinschreibung, in der Prozent-Kodierung (`%C3%9F` = `ß`), in einem abschließenden `/`, im Schema (`http`/`https`) oder im Query-String unterscheiden.
- **AK2 — Gegenprobe zu AK1:** Gegeben Status 404 und ein Referer der eigenen Domain mit einem anderen Pfad als dem angefragten — Dann wird wie bisher gemeldet (AK5 `grundgeruest`).
- **AK3 — Ignorierte Pfade:** Gegeben die Konfiguration `alerts.erfassung.http_404_ignorieren` enthält Muster (z. B. `entwickler/*`, `manifest.json`) — Wenn eine 404-Antwort mit internem Referer einen Pfad hat, der einem Muster entspricht — Dann wird keine Meldung verschickt. Muster wie bei `Request::is()`: Pfad ohne führenden `/`, `*` als Platzhalter, Groß- und Kleinschreibung egal.
- **AK4 — Gegenprobe zu AK3:** Gegeben Muster sind gesetzt — Wenn der Pfad keinem Muster entspricht — Dann wird wie bisher gemeldet.
- **AK5 — Konfiguration:** Der Standard für `alerts.erfassung.http_404_ignorieren` ist eine leere Liste (Verhalten unverändert). Er lässt sich über die Umgebungsvariable `ALERTS_HTTP_404_IGNORIEREN` als kommagetrennte Liste setzen (Leerzeichen um die Einträge werden entfernt, leere Einträge ignoriert) oder in der veröffentlichten `config/alerts.php` als Array.
- **AK6 — Doku:** README nennt die beiden Regeln in der Erfassungs-Tabelle (404) und `ALERTS_HTTP_404_IGNORIEREN` in der Konfigurations-Tabelle; CHANGELOG hat einen Eintrag unter „Unveröffentlicht“.

## Offene Punkte
