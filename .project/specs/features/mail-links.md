<!-- spec-status: ungeprueft -->
# Links in der Alert-Mail

## Zweck
URL, Referer und ausgeschriebene Freigabe-Adresse stehen in der Mail als Link, nicht als reiner Text (`src/Resources/views/mail/alert.blade.php`); nicht jedes Mail-Programm verlinkt sie selbst (User 2026-10-23).

Ergänzt AK14 (Inhalt) der Spec [grundgeruest](grundgeruest.md).

## Regeln
- Sonderzeichen in der Adresse (`&`, `"`, `<`): im `href` und im Linktext escaped, die Signatur der Freigabe-Adresse bleibt gültig (Link führt auf dieselbe Adresse).
- Andere Details (außer `Referer`) bleiben Text, auch wenn ihr Wert eine Adresse ist.
- Telegram-Vorlage bleibt unverändert (Telegram verlinkt selbst); die Mail hat keinen zusätzlichen Text-Teil.

## Akzeptanzkriterien
- **AK1 — URL verlinkt:** Gegeben eine Meldung mit URL — Wenn die Mail erzeugt wird — Dann steht die URL im HTML-Teil als Link (`<a href="<url>">`), dessen Text die URL ist.
- **AK2 — Referer verlinkt:** Gegeben eine Meldung mit dem Detail `Referer`, dessen Wert mit `http://` oder `https://` beginnt — Wenn die Mail erzeugt wird — Dann steht der Referer als Link auf genau diesen Wert, Text ist der Wert.
- **AK3 — Freigabe-Adresse verlinkt:** Gegeben eine Meldung — Wenn die Mail erzeugt wird — Dann ist die unter „Meldung freigeben“ ausgeschriebene Freigabe-Adresse ebenfalls ein Link auf dieselbe Adresse; „Meldung freigeben“ bleibt ein Link.
- **AK4 — Nur http(s):** Gegeben ein Wert für URL oder `Referer`, der nicht mit `http://` oder `https://` beginnt (z. B. `javascript:…`) — Dann wird er nicht verlinkt, sondern wie bisher escaped als Text ausgegeben.

## Offene Punkte
