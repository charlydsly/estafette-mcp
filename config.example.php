<?php

// Example configuration. Copy to config.php, or better, run "php bin/estafette init",
// which asks for the password without displaying it and tests the connection.
// config.php is ignored by git: never commit it.
//
// Exemple de configuration. Copiez-le en config.php, ou mieux, lancez
// "php bin/estafette init" : le mot de passe est saisi sans s'afficher et la
// connexion est testée. config.php est ignoré par git : ne le versionnez jamais.

return [
    'account' => [
        'email' => 'you@example.com',
        'name' => 'Camille Exemple',  // sender name / nom d'expéditeur
    ],
    'imap' => [
        'host' => 'mail.example.com',
        'port' => 993,
        'encryption' => 'ssl',        // "ssl" (993) or "starttls" (143)
        'username' => 'you@example.com',
        'password' => 'change-me',    // or leave out and set ESTAFETTE_IMAP_PASSWORD
        'verify_peer' => true,        // keep true: the server certificate is checked
        'timeout' => 30,
    ],
    // What the agent may do / ce que l'agent a le droit de faire :
    //   read   = read only / lecture seule
    //   draft  = read + sort + write drafts only, nothing is sent (default)
    //   send   = + direct sending (capped per hour)
    //   delete = + move to Trash (never a permanent deletion)
    'access' => 'draft',
    // Optional direct-send rules. Empty list allows all. Review in /settings#access.
    // Règles facultatives pour les envois directs. Liste vide pour tout autoriser. Vérifiez dans /settings#access.
    // 'delivery' => ['require_approval' => true, 'allowed_recipients' => ['@example.org'], 'allow_forward' => false],
    'timezone' => 'Europe/Paris',     // dates returned to the agent / fuseau des dates
    'language' => 'en',               // "en" or "fr": reply and forward headers / en-têtes de réponse et de transfert
    // Sending: same server and password as IMAP unless set here.
    // Envoi : même serveur et mot de passe qu'IMAP, sauf réglage ici.
    'smtp' => [
        'port' => 465,
        'encryption' => 'ssl',        // "ssl" (465) or "starttls" (587)
        // 'host' => 'smtp.example.com',
        // 'username' => '…', 'password' => '…' (or ESTAFETTE_SMTP_PASSWORD)
    ],
    // Remote access for ChatGPT, Claude… (https address of this installation, without /mcp).
    // Accès à distance pour ChatGPT, Claude… (adresse https de l'installation, sans /mcp).
    // 'public_url' => 'https://estafette.example.com',
    // HTML signature (install with "php bin/estafette signature file.html").
    // 'signature' => __DIR__ . '/storage/signature.html',
    // New email events / alertes « nouveau mail » (docs/events.md), watcher run by cron:
    // 'events' => ['enabled' => true, 'folders' => ['INBOX'], 'watch_seconds' => 840],
    // Alerts for Claude through a Claude Code routine (docs/claude.md) / alertes pour Claude par une routine :
    // 'events' => ['claude_routine' => ['url' => 'https://api.anthropic.com/v1/claude_code/routines/trig_…/fire', 'token' => 'sk-ant-oat01-…']],
    // Updates: /settings checks GitHub Releases twice a day; false turns it off.
    // Mises à jour : /settings regarde GitHub deux fois par jour ; false pour désactiver.
    // 'updates' => ['check' => true],
    'limits' => [
        'max_sends_per_hour' => 20,   // direct sending cap / plafond d'envois
        'max_fetch_bytes' => 400000,  // bytes read at most per message
        'max_body_chars' => 20000,    // body characters returned by default
    ],
];
