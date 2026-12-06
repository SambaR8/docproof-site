<?php
// Fichier ecrit par install.php (jamais dans git). Peut aussi etre rempli a la main a partir de ce modele.
return [
    'base_url' => 'https://docproof.example.org',       // adresse du site (liens des mails)
    // Base MySQL de l'hebergement OVH, ou SQLite en local :
    'db_dsn' => 'mysql:host=XXXXX.mysql.db;dbname=XXXXX;charset=utf8mb4', 'db_user' => 'XXXXX', 'db_pass' => 'XXXXX',
    // 'db_dsn' => 'sqlite:' . __DIR__ . '/data/site.sqlite', 'db_user' => null, 'db_pass' => null,
    // Jeton du moteur : on ne garde que son empreinte sha256 (le jeton va dans /notebooks/docproof/docproof.env)
    'worker_token_hash' => '',
    'data_dir' => __DIR__ . '/data',                     // protege par data/.htaccess
    'lease_seconds' => 600,                              // sans signe de vie pendant 10 min, le lot repart en file
    'max_attempts' => 6,                                 // au-dela, le lot passe en echec
    'timezone' => 'Europe/Paris',
];
