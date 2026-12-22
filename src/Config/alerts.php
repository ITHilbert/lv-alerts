<?php

declare(strict_types=1);

return [

    /*
    |---------------------------------------------------------------------------
    | Schalter
    |---------------------------------------------------------------------------
    | false = keine Erfassung und kein Versand. Gedacht für lokale Entwicklung
    | und Tests, damit dort keine echten Meldungen verschickt werden.
    */
    'enabled' => filter_var(env('ALERTS_ENABLED', true), FILTER_VALIDATE_BOOL),

    /*
    |---------------------------------------------------------------------------
    | Aktive Kanäle
    |---------------------------------------------------------------------------
    | Kommagetrennt, z.B. 'mail,telegram'. Der String wird im Code geparst.
    | Kanäle: mail, telegram, ntfy (eigener ntfy-Server), datenbank (Postfach
    | in der Tabelle `alerts_postfach`, Migration nötig).
    | Ein Kanal ohne vollständige Konfiguration wird still übersprungen, damit
    | ein fehlender Schlüssel nicht zu einem Abbruch der Meldung führt.
    */
    'channels' => env('ALERTS_CHANNELS', 'mail,telegram'),

    /*
    |---------------------------------------------------------------------------
    | Kanäle je Quelle
    |---------------------------------------------------------------------------
    | Schlüssel: exception, log, meldung, 404, 403. Wert: Liste von Kanälen
    | ('mail', 'telegram', 'ntfy', 'datenbank'), z.B. '404' => ['mail'].
    | Nicht gesetzt = alle aktiven Kanäle aus `channels`. Leere Liste = für diese
    | Quelle kein Versand. Ein Kanal der Liste wird nur genutzt, wenn er in
    | `channels` aktiv und eingerichtet ist. Unbekannte Namen werden ignoriert
    | und als Warnung ins Log geschrieben.
    | Env je Quelle: ALERTS_KANAELE_<QUELLE> (kommagetrennt, z.B. 'mail,telegram').
    | Nicht gesetzt oder leer = Eintrag fehlt (alle aktiven Kanäle).
    */
    'kanaele' => array_filter(
        array_map(
            static function (string $quelle): ?array {
                $wert = trim((string) env('ALERTS_KANAELE_'.strtoupper($quelle), ''));

                return $wert === '' ? null : array_values(array_filter(array_map('trim', explode(',', $wert)), static fn (string $k): bool => $k !== ''));
            },
            array_combine(['exception', 'log', 'meldung', '404', '403'], ['exception', 'log', 'meldung', '404', '403']),
        ),
        static fn (?array $liste): bool => $liste !== null,
    ),

    /*
    |---------------------------------------------------------------------------
    | Mail
    |---------------------------------------------------------------------------
    | to: Eine oder mehrere Adressen, kommagetrennt. Leer = Mail-Kanal inaktiv.
    | to_je_quelle: Empfänger je Quelle (exception, log, meldung, 404, 403), Env
    | ALERTS_MAIL_TO_<QUELLE>. Leer oder nicht gesetzt = `to`.
    | mailer: null nutzt den Standard-Mailer der App (MAIL_MAILER). Ein eigener
    | Mailer aus config/mail.php ist nur nötig, wenn Alarme anders zugestellt
    | werden sollen als der Rest der App.
    | fehlertext: Standard true, weil Fehlertexte für den Betreiber zur
    | Fehlersuche gebraucht werden. Die Mail geht nur an die eigenen Adressen.
    */
    'mail' => [
        'to' => env('ALERTS_MAIL_TO'),
        'to_je_quelle' => [
            'exception' => env('ALERTS_MAIL_TO_EXCEPTION'),
            'log' => env('ALERTS_MAIL_TO_LOG'),
            'meldung' => env('ALERTS_MAIL_TO_MELDUNG'),
            '404' => env('ALERTS_MAIL_TO_404'),
            '403' => env('ALERTS_MAIL_TO_403'),
        ],
        'mailer' => env('ALERTS_MAILER'),
        'fehlertext' => filter_var(env('ALERTS_MAIL_FEHLERTEXT', true), FILTER_VALIDATE_BOOL),
    ],

    /*
    |---------------------------------------------------------------------------
    | Telegram
    |---------------------------------------------------------------------------
    | Telegram ist ein Drittanbieter außerhalb der EU. Fehlertexte können
    | personenbezogene Daten enthalten (z.B. Werte aus einer Exception-Nachricht),
    | daher ist der Fehlertext standardmäßig AUS (Privacy by Default). Wer ihn
    | aktiviert, übernimmt diese Verantwortung bewusst.
    |
    | timeout: Der Versand läuft ohne Queue. Ein hängender Bot-Aufruf darf den
    | PHP-Prozess nicht lange belegen, deshalb knapp bemessen.
    | api_url ist fest, damit kein Env-Fehler den Token an einen fremden Host sendet.
    */
    'telegram' => [
        'bot_token' => env('ALERTS_TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('ALERTS_TELEGRAM_CHAT_ID'),
        'fehlertext' => filter_var(env('ALERTS_TELEGRAM_FEHLERTEXT', false), FILTER_VALIDATE_BOOL),
        'api_url' => 'https://api.telegram.org',
        'timeout' => env('ALERTS_TELEGRAM_TIMEOUT', 5),
        'connect_timeout' => env('ALERTS_TELEGRAM_CONNECT_TIMEOUT', 3),
    ],

    /*
    |---------------------------------------------------------------------------
    | ntfy (Push über einen eigenen ntfy-Server)
    |---------------------------------------------------------------------------
    | url: Basis-URL des Servers, z.B. 'https://ntfy.example.org'. Gesendet wird
    | per POST an <url>/<topic>. Fehlen url oder topic, wird der Kanal still
    | übersprungen. token: Access-Token (Bearer); leer = offener Server.
    | prioritaet: min, low, default, high, urgent. tags: kommagetrennt (Emoji-
    | Kürzel von ntfy, z.B. 'warning,rotating_light').
    | Der Push-Text enthält nie die URL der Anfrage und nie die Details der
    | Meldung. fehlertext: Standard aus (Privacy by Default), wie bei Telegram.
    | timeout: Der Versand läuft ohne Queue, deshalb knapp bemessen.
    */
    'ntfy' => [
        'url' => env('ALERTS_NTFY_URL'),
        'topic' => env('ALERTS_NTFY_TOPIC'),
        'token' => env('ALERTS_NTFY_TOKEN'),
        'prioritaet' => env('ALERTS_NTFY_PRIORITAET', 'default'),
        'tags' => env('ALERTS_NTFY_TAGS', 'warning'),
        'fehlertext' => filter_var(env('ALERTS_NTFY_FEHLERTEXT', false), FILTER_VALIDATE_BOOL),
        'timeout' => env('ALERTS_NTFY_TIMEOUT', 5),
        'connect_timeout' => env('ALERTS_NTFY_CONNECT_TIMEOUT', 3),
    ],

    /*
    |---------------------------------------------------------------------------
    | Datenbank (Postfach)
    |---------------------------------------------------------------------------
    | Der Kanal `datenbank` legt jede Meldung als offene Zeile in der Tabelle
    | `alerts_postfach` ab (Migration im Paket: `php artisan migrate`). Abgeholt
    | wird über den Port ITHilbert\Alerts\Contracts\Postfach oder per HTTP.
    | Der Text ist derselbe wie bei ntfy (ohne URL und Details).
    | fehlertext: Standard aus.
    */
    'datenbank' => [
        'fehlertext' => filter_var(env('ALERTS_DATENBANK_FEHLERTEXT', false), FILTER_VALIDATE_BOOL),
    ],

    /*
    |---------------------------------------------------------------------------
    | Postfach abholen per HTTP
    |---------------------------------------------------------------------------
    | POST /<freigabe.prefix>/postfach/abholen mit `Authorization: Bearer <token>`
    | liefert die offenen Meldungen als JSON und markiert sie als zugestellt.
    | token leer = Route aus (404). Gedrosselt auf 30 Aufrufe je Minute und IP.
    */
    'postfach' => [
        'token' => env('ALERTS_POSTFACH_TOKEN'),
    ],

    /*
    |---------------------------------------------------------------------------
    | Drosselung
    |---------------------------------------------------------------------------
    | sperre_stunden: Ein identischer Fingerabdruck wird in diesem Zeitraum nicht
    | erneut verschickt, sondern nur gezählt. 24 h bedeutet: höchstens eine
    | Meldung pro Fehlerursache und Tag. Freigabe vorzeitig per `alerts:reset`.
    |
    | store: Bewusst der Cache statt der Datenbank. Meldungen sollen auch dann
    | funktionieren, wenn genau die Datenbank ausgefallen ist. null = Standard-Store.
    | prefix: Präfix für Cache-Schlüssel, um Kollisionen mit anderen Packages
    | im selben Store zu vermeiden.
    | ersatz_pfad: Verzeichnis für die Ersatz-Sperre im Dateisystem. Fällt der
    | Store aus (z.B. database-Store ohne Datenbank), sperrt und zählt die
    | Drosselung dort weiter, damit keine Meldungsflut entsteht.
    */
    'drosselung' => [
        'sperre_stunden' => env('ALERTS_SPERRE_STUNDEN', 24),
        'store' => env('ALERTS_CACHE_STORE'),
        'prefix' => 'alerts',
        'ersatz_pfad' => env('ALERTS_ERSATZ_PFAD', storage_path('framework/alerts-drosselung')),
    ],

    /*
    |---------------------------------------------------------------------------
    | Erfassung
    |---------------------------------------------------------------------------
    | exceptions: Unbehandelte Exceptions über den Exception-Handler. Nur Fehler,
    | die Laravel ohnehin meldet – dontReport-Ausnahmen bleiben außen vor.
    | log: Log-Einträge ab Level `critical`. Darunter sind Einträge Routinerauschen.
    | http_404: 404 erfassen. Sofort gemeldet werden nur dringende Pfade
    | (http_404_dringend, Betreff „[DRINGEND] …“). Alle übrigen 404 – außer
    | Scanner- und ignorierten Pfaden – sammelt das Paket je Kalendertag
    | (app.timezone) im Cache der Drosselung (IP und User-Agent verschlüsselt) und
    | verschickt sie einmal täglich als Sammelmail (Befehl alerts:404-sammelmail,
    | per Scheduler; die App braucht den Cron `* * * * * php artisan schedule:run`).
    | Oben stehen „Eigene tote Links“ (Referer der eigenen Domain, anderer Pfad),
    | darunter „Weitere 404“. Eine Häufungs-Meldung gibt es nicht mehr.
    | http_404_dringend: Pfad-Muster wie bei http_404_ignorieren; gehen Scanner-
    | und Ignorierliste vor. Das Impressum ist immer dringend; Einträge
    | aus Env (kommagetrennt, z.B. "datenschutz,agb") und Projekt-Config kommen dazu.
    | http_404_ignorieren: Pfad-Muster wie bei Request::is() (ohne führenden /,
    | * als Platzhalter, Groß-/Kleinschreibung egal), z.B. ['entwickler/*', 'manifest.json'].
    | Env: kommagetrennt. Diese Pfade fehlen in der Sammelmail.
    | http_404_scanner: Pfade, die automatische Scanner abklopfen (.env, WordPress,
    | GraphQL, Backups …). Eigener Schlüssel, damit eine Projekt-Liste in
    | http_404_ignorieren sie nicht verdrängt – beide Listen gelten zusammen.
    | Muster wie bei http_404_ignorieren. Eigene Liste ersetzt den Standard,
    | [] schaltet ihn ab. Bewusst ohne Umgebungsvariable.
    | http_404_sammelmail: `uhrzeit` des täglichen Versands (HH:MM, Standard 07:00),
    | `pfade` = höchstens so viele Pfade in der Mail, der Rest als „… und n weitere“.
    | ip_kuerzen: IP in 404-/403-Meldungen gekürzt anzeigen (IPv4 letzter Block 0,
    | IPv6 die ersten 48 Bit), auch in der Sammelmail.
    | http_403: Nur bei angemeldetem Nutzer. Anonyme 403 sind meist Scanner.
    */
    'erfassung' => [
        'exceptions' => filter_var(env('ALERTS_EXCEPTIONS', true), FILTER_VALIDATE_BOOL),
        'log' => filter_var(env('ALERTS_LOG', true), FILTER_VALIDATE_BOOL),
        'http_404' => filter_var(env('ALERTS_HTTP_404', true), FILTER_VALIDATE_BOOL),
        'http_404_ignorieren' => array_values(array_filter(
            array_map('trim', explode(',', (string) env('ALERTS_HTTP_404_IGNORIEREN', ''))),
            static fn (string $eintrag): bool => $eintrag !== '',
        )),
        'http_404_scanner' => [
            // Umgebungsdateien und Repository
            '.env', '.env.*', '*.env', '*/.env.*', '.git', '.git/*', '*/.git/*', '.svn/*', '.ds_store', '*/.ds_store',
            // WordPress
            'wp-json', 'wp-json/*', 'wp-login.php', '*/wp-login.php', 'wp-admin', 'wp-admin/*', '*/wp-admin/*',
            'wp-content/*', '*/wp-content/*', 'wp-includes/*', '*/wp-includes/*', 'wp-config.php', 'wp-config.php.*',
            'xmlrpc.php', '*/xmlrpc.php',
            // Datenbank-Werkzeuge und Server-Infos
            'phpmyadmin', 'phpmyadmin/*', '*/phpmyadmin/*', 'pma/*', 'adminer.php', 'phpinfo.php', 'info.php',
            'server-status', 'cgi-bin/*', 'vendor/phpunit/*', '*/vendor/phpunit/*',
            // GraphQL
            'graphql', 'graphql/*', '*/graphql', '*/graphql/*',
            // Falsch aufgelöste Links aus Seitentexten
            'mailto:*', '*/mailto:*', 'tel:*', '*/tel:*',
            // Backups und Dumps
            '*.sql', '*.sql.gz', '*.bak', '*.old', '*.swp',
            // Sitemap-Scanner (#946): Varianten, die Scanner statt /sitemap.xml abklopfen.
            // Keine Platzhalter wie sitemap*, sonst trifft es die echte Sitemap.
            'sitemap_index.xml', 'wp-sitemap.xml', 'sitemap.xml.gz', 'sitemap_index.xml.gz',
            'sitemap-index.xml', 'sitemap-index.xml.gz', 'sitemaps.xml',
            // Source-Maps und Konfigurationsdateien (#4427); config.* nur im Wurzelpfad
            '*.map', 'config.json', 'config.js',
            // Laravel-Debugwerkzeuge (#4427): ist Telescope installiert, antwortet die Route selbst
            'telescope', 'telescope/*', '_ignition/*',
            // Joomla (#4427), z. B. Plugin Sourcerer
            'administrator/*', 'plugins/system/*', 'language/*/*.ini',
            // Livewire (#4427): Livewire 3 beantwortet /livewire/update selbst, Livewire 4 nutzt eine gehashte Update-URI
            'livewire/update', 'public/livewire/*',
            // Konfig-Sonden (#4448): Build-Manifeste, Laufzeit- und Firebase-Konfiguration, OpenID-Discovery; nur im Wurzelpfad
            '.vite/*', 'asset-manifest.json', 'env.js', 'env.json', 'runtime-config.js', 'runtime-config.json',
            'firebase-config.json', '.well-known/openid-configuration',
            // Weitere Konfig-Sonden (#4467), nur im Wurzelpfad
            'openapi.json', 'appsettings.json', 'env-config.js', 'storage/logs/*',
        ],
        // Impressum immer (#4467); Einträge aus der Umgebung und der Projekt-Config kommen dazu, ersetzen es nicht.
        'http_404_dringend' => array_values(array_unique(array_filter(
            array_map(
                static fn (string $eintrag): string => trim(ltrim(trim($eintrag), '/')),
                ['impressum', 'imprint', '*/impressum', '*/imprint', ...explode(',', (string) env('ALERTS_404_DRINGEND', ''))],
            ),
            static fn (string $eintrag): bool => $eintrag !== '',
        ))),
        'http_404_sammelmail' => [
            'uhrzeit' => (string) env('ALERTS_404_SAMMELMAIL_UHRZEIT', '07:00'),
            'pfade' => 100,
        ],
        'ip_kuerzen' => filter_var(env('ALERTS_IP_KUERZEN', false), FILTER_VALIDATE_BOOL),
        'http_403' => filter_var(env('ALERTS_HTTP_403', true), FILTER_VALIDATE_BOOL),
    ],

    /*
    |---------------------------------------------------------------------------
    | Freigabe
    |---------------------------------------------------------------------------
    | link_gueltig_tage: Gültigkeit des signierten Links in Mail/Telegram.
    | prefix: URL-Präfix der Freigabe-Routen.
    | middleware: Throttle schützt die Freigabe-Route vor Missbrauch durch
    | Brute-Force auf Signaturen.
    |
    | Der Link öffnet nur eine Bestätigungsseite. Freigegeben wird erst per POST.
    | Grund: Mail-Scanner und Link-Vorschauen rufen URLs automatisch per GET auf;
    | ein GET-Freigabe würde Sperren ungewollt lösen.
    */
    'freigabe' => [
        'link_gueltig_tage' => env('ALERTS_FREIGABE_TAGE', 7),
        'prefix' => 'alerts',
        'middleware' => ['web', 'throttle:6,1'],
    ],

];
