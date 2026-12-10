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
    //   draft  = read + sort (mark, move, create folders); drafts in phase 2 (default)
    //   send   = + send email (phase 2)
    //   delete = + move to Trash (never a permanent deletion)
    'access' => 'draft',
    'timezone' => 'Europe/Paris',     // dates returned to the agent / fuseau des dates
    'limits' => [
        'max_fetch_bytes' => 400000,  // bytes read at most per message
        'max_body_chars' => 20000,    // body characters returned by default
    ],
];
