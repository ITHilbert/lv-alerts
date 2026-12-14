# Plan drossel-ersatz (#3342)

Stand: Spec geschrieben; nächster Schritt test-writer T1.
Bestehende Tests: tests/Feature/DrosselungTest.php, tests/Feature/ScannerRauschenTest.php (Fake KaputterCacheStore), tests/Feature/Http404RauschenTest.php

## Gehört in ein Paket für alle?
Nutzende Apps: access-programmierer.com, berichte, consentlaw, corlog-online.de, db-anonymizer, dokumente, excel-programmierer.com, gallerie, homepage-betreuung.com, it-entwickler-hilbert.de, it-hilbert.com, kunden, newLV, start.lan, upload, vba-programmierer.com, wp-updates.
a) alle mit DB-/Redis-Cache betroffen; b) kein geändertes Verhalten bei gesundem Store; c) Ersatz nur im Fehlerfall, Pfad einstellbar. Entscheidung: für alle bauen, Patch 1.3.1.

- [ ] T1 (AK1, AK2, AK4–AK7; AK3 entfällt) [pro] Ersatz-Sperre (FileStore) in CacheDrosselung, Config `ersatz_pfad`, README, CHANGELOG — Tests: tests/Feature/DrosselErsatzTest.php
