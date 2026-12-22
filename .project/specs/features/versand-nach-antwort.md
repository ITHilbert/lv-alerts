# Versand nach der Antwort und Nachversand

Ergänzt [grundgeruest](grundgeruest.md) (AK15, AK16, AK17). Anlass: #4620.

## Zweck
Der Besucher wartet nie auf den Versand einer Meldung. Keine Queue, kein Worker nötig. Scheitert der Versand, geht die Meldung nicht verloren.

## Regeln
- Web-Anfrage → Sperre, Aufbau und Versand der Meldung laufen erst, wenn die Antwort an den Besucher übergeben ist. Gilt für alle Quellen: Exception, Log, 404 dringend, 403, Port.
- Erfasst wird sofort: Adresse, Muster, Details und Zeitpunkt stammen aus der Anfrage, nicht vom Versand.
- Befehl, Scheduler, Queue-Worker → Versand sofort wie bisher; dort wartet kein Besucher, und ein Worker beendet sich lange nicht. Das gilt auch, wenn der Prozess intern eine Anfrage bearbeitet (`Kernel::handle()`, `Route::dispatch()`). Nur in Tests (`APP_ENV=testing`) zählt eine laufende Anfrage in der Konsole als Web-Anfrage.
- Die 404-Sammelmail bleibt unberührt, sie hat ihr eigenes Nachholen.
- Abgelegt wird nur, wenn alle versuchten Kanäle gescheitert sind. Kam die Meldung über einen Kanal an, gilt sie als zugestellt. Ist beim Nachversand kein Kanal mehr eingerichtet, gibt es nichts zuzustellen; das Abgelegte entfällt.
- Abgelegte Meldungen: im Cache-Store der Drosselung, verschlüsselt, höchstens 3 Tage ab Vorfall und höchstens 50 Stück.

## Akzeptanzkriterien
- **AK1 — Besucher wartet nicht:** Gegeben ein langsamer Kanal, Wenn eine Web-Anfrage eine Meldung auslöst (dringender 404, 403 angemeldet, Exception, `Log::critical`, Port), Dann ist die Antwort fertig, bevor der Kanal aufgerufen wird, und die Meldung geht danach genau einmal raus.
- **AK2 — Ohne Web-Anfrage sofort:** Gegeben ein Befehl oder Queue-Worker, Wenn dort eine Meldung entsteht, Dann ist sie beim Rücksprung aus dem Aufruf verschickt.
- **AK3 — Abbruch ohne geordnetes Ende:** Gegeben die Anfrage endet, ohne dass Laravel sie abschließt (`exit`, fataler Fehler), Dann wird die vorgemerkte Meldung beim Ende des PHP-Prozesses verschickt.
- **AK4 — Inhalt vom Vorfall:** Der Zeitpunkt in der Meldung ist der des Vorfalls, nicht der des Versands, auch beim Nachversand. Adresse, Details, Wiederholungen und Freigabe-Link bleiben beim Nachversand gleich.
- **AK5 — Nichts geht verloren:** Gegeben alle versuchten Kanäle scheitern, Dann wird die Meldung abgelegt, die Sperre bleibt gesetzt, und die Antwort bleibt unverändert.
- **AK6 — Nachversand:** `alerts:nachversand` verschickt Abgelegtes, älteste zuerst, jede genau einmal. Scheitert eine, kommt sie zurück, der Lauf endet mit Exit-Code 1 und versucht die übrigen erst beim nächsten Mal. Nach jedem gescheiterten Nachversand wartet diese Meldung länger: 10, 20, 40 Minuten und so weiter, höchstens 6 Stunden. Der erste Nachversand ist sofort fällig. Wartende halten jüngere nicht auf. *Warum:* Nimmt ein Mailserver an und antwortet zu spät, käme dieselbe Meldung sonst alle 5 Minuten; eine unzustellbare blockierte alle übrigen. Der Scheduler startet den Befehl alle 5 Minuten, aber nur, wenn etwas fällig ist. Zusätzlich wird Fälliges nach jeder erfolgreich verschickten Meldung nachgeholt, damit es auch ohne Cron ankommt.
- **AK7 — Grenzen:** Älter als 3 Tage → verfällt, wird nicht verschickt. Sind 50 Meldungen abgelegt → die neue wird nicht abgelegt, Log auf `warning` mit Fingerabdruck. Im Cache steht kein Klartext aus der Meldung.
- **AK8 — Ablage nicht verfügbar:** Cache gestört oder Eintrag nicht lesbar (z. B. neuer `APP_KEY`) → Log auf `warning`, Anfrage und Befehl brechen nicht mit einer Exception ab; unlesbare Einträge werden verworfen. Exit-Code des Befehls: Cache gestört → 1, nur Unlesbares verworfen → 0.
- **AK11 — Log gestört:** Gegeben der Kanal scheitert und das Log lässt sich nicht schreiben (z. B. Platte voll), Dann wird die Meldung trotzdem abgelegt bzw. zurückgelegt, und weder Anfrage noch Befehl brechen mit einer Exception ab.
- **AK9 — Keine Schleife:** Fehler oder kritische Logs während des Versands nach der Antwort oder beim Nachversand lösen keine neue Meldung aus.
- **AK10 — Abgeschaltet:** Bei `ALERTS_ENABLED=false` verschickt auch der Nachversand nichts. Abgelegtes bleibt bis zu seinem Ablauf liegen, der Befehl endet mit 0.
