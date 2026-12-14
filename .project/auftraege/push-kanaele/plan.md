# Plan: push-kanaele

Spec: [push-kanaele.md](../../specs/features/push-kanaele.md) · Branch: `feature/push-kanaele` (Paket-Repo)

## Aufgaben
- [x] T1 (AK1–AK8) test-writer: Tests für ntfy, Postfach, Mehrkanal, Kanäle je Quelle, Push-Text — Tests: tests/Feature/NtfyKanalTest.php tests/Feature/PostfachTest.php tests/Feature/PushKanaeleTest.php
- [x] T2 (AK1–AK8) [senior] Migration, Modell, `Postfach`-Port und Implementierung, ntfy-Adapter, Notification-Kanäle, Versand, Config, Route, View — Tests: tests/Feature/NtfyKanalTest.php tests/Feature/PostfachTest.php tests/Feature/PushKanaeleTest.php
- [ ] T3 (AK9) [junior] README, CHANGELOG, Feature-Index

Bestehende Tests: tests/Feature/KanaeleJeQuelleTest.php tests/Feature/VersandTest.php tests/Feature/KonfigurationTest.php tests/Feature/ProjektConfigTest.php tests/Feature/EmpfaengerJeQuelleTest.php

## Stand
T1 Tests e5f24f4 (34 neue, rot vor dem Code, grünbar 34/34). T2 [senior]: GATE grün, Paket-Suite 531 grün, Pint ok.
Offener Punkt a7aa1d5eca18ee0f2: AK-fremd (Annahmen Drosselung 30/min, Query-Builder statt Modell, Spaltenlängen, Kopfzeilen-Kodierung — keine AK-Aussage berührt; Punkt 6/7 sind Nicht-Ziel bzw. bestehendes 404-Verhalten)
Abweichung a7aa1d5eca18ee0f2: Fehlalarm: Coder meldet keine Abweichung, die Gate-Zeile ist nur der Platzhalter vor der Abgabe
Echtlauf: entfällt (Paket ohne UI; Route und Kanäle über Feature-Tests mit echtem Routing und Http-Fake belegt)
Layout: entfällt (keine Oberfläche)
Annahme im Code: keine
Review: Pflicht (Risiko kritisch: Migration, neue Route, Token) — am Ende des Stapels.
Offener Punkt a59665a21740b31ec: AK-fremd (Hinweis zum Tag `alerts-migrations` nur im CHANGELOG, README bewusst ohne; Doku-Entscheidung, keine AK-Aussage berührt)
Abweichung a59665a21740b31ec: Fehlalarm: Coder meldet keine Abweichung
Echtlauf: entfällt (kein ntfy-Server im Automode erreichbar; Umlaut-Header von Hand prüfen, siehe pruefung.md)
Review 0/2: 2 muss, 2 sollte, 3 kann — muss 1 behoben, muss 2 als „Für Joerg“ entschieden (pruefung.md). Review: freigegeben nach Korrektur.
