<!-- spec-status: ungeprueft -->
# Postfach-Nachricht

Meldung im Kanal `datenbank` (Tabelle `alerts_postfach`), die ein anderes System abholt. Feature: [push-kanaele](../features/push-kanaele.md). Spaltentypen und Indizes: Migration `database/migrations/2026_11_22_000000_create_alerts_postfach_table.php`.

## Felder
| Feld | Pflicht | Bedeutung und Regeln |
|---|---|---|
| id | ja | fortlaufende Kennung |
| projekt | ja | Projektname (`APP_NAME`) |
| umgebung | ja | Umgebung der App |
| quelle | ja | `exception`, `log`, `meldung`, `404`, `403` |
| titel | ja | Titel der Meldung |
| text | ja | Push-Text ohne URL der Anfrage und ohne Details (AK8 push-kanaele) |
| fingerabdruck | ja | Fingerabdruck der Meldung |
| zugestellt_am | nein | null, bis die Nachricht abgeholt wurde |
| created_at | – | Zeitpunkt der Meldung; beim Abholen als `erstellt` geliefert |

## Zustände
| Zustand | Bedeutung | Übergänge |
|---|---|---|
| offen | `zugestellt_am` ist null | → zugestellt beim Abholen (`Postfach::abholen` oder `POST …/postfach/abholen`) |
| zugestellt | `zugestellt_am` gesetzt | keine; wird nicht erneut geliefert |

## Beziehungen
Keine.

## Offene Punkte
