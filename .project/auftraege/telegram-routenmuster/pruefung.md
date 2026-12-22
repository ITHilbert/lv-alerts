# Prüfung: telegram-routenmuster — 2026-12-22
Branch `task/telegram-routenmuster-4555`, Stand 6254536.

| Kriterium / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| AK20 „Meldung aus Exception, Log oder Port … steht in Telegram statt der Adresse das Routen-Muster“ | bestanden | `TelegramAdresseTest` (alle drei Quellen, auch gekürzter Fehlertext) |
| AK20 „und kein Parameterwert“ | bestanden | Test prüft die ganze Nutzlast; eigene Probe: Präfix-Parameter, Query, Fallback-Route, Domain-Route |
| AK20 „Ohne Parameter steht dort die Adresse wie bisher“ | bestanden | `/kaputt` im Test; Probe `/ohne` |
| AK20 „ohne gefundene Route steht keine Adresse“ | bestanden | Test mit Log im Ereignis `Routing` |
| AK20 „Die Domain bleibt“ | bestanden | Probe: `http://firma.example.com/x/{name}` |
| AK20 „Die Mail nennt weiter die volle Adresse ohne Query-String“ | bestanden | volle Adresse: `TelegramAdresseTest`; `url` unverändert aus `$request->url()` |
| AK14 übrige Inhalte | bestanden | ganze Paket-Suite grün, Vorlage nur in der URL-Zeile geändert |

## Sicherheit
ntfy und Postfach nennen die Adresse nicht (`push/alert.blade.php`). 403/404 bewusst ausgenommen.
## Regressionen
`vendor/bin/phpunit`: 584 grün (Laravel 13.40). Unter Laravel 12 nicht ausgeführt.
`Vorfall::$urlMuster` ist optional und steht am Ende.
## Funde: 0 muss, 0 sollte, 1 kann
- kann: `src/Application/AktuelleAnfrage.php:16` — Neue Methode im Interface bricht eigene Implementierungen, auch Test-Attrappen; in den lokalen Projekten gibt es keine. Der Changelog-Abschnitt „Upgrade“ könnte es nennen.
## Neue Tasks: keine
## Fazit: freigegeben

## Behebung (Moderator)
- kann, Interface-Methode: Hinweis im Changelog unter „Upgrade“ ergänzt. Dazu Leerzeile im Telegram-Text entfernt.
