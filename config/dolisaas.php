<?php

/*
 * 01Solutions : Dolibarr en ligne. Une instance Dolibarr par client :
 * sa base, son dossier documents et sa configuration, sur un code Dolibarr partagé.
 * Adresse d'une instance : <scheme>://<sous-domaine>.<base_domain>[:port]
 */
return [
    // Code Dolibarr partagé par toutes les instances (copie de l'instance modèle)
    'code_dir' => env('DOLISAAS_CODE_DIR', base_path('dolibarr/htdocs')),
    // PHP en ligne de commande pour les tâches de fond (réserve, effacement des bases).
    // Vide : détecté automatiquement. À fixer si le serveur web tourne en PHP-FPM, ex. /usr/bin/php
    'php_binary' => env('DOLISAAS_PHP_BINARY'),
    // Un dossier par instance : conf.php, status.json, documents/
    'instances_dir' => env('DOLISAAS_INSTANCES_DIR', storage_path('app/instances')),

    /*
     * Gammes : une offre Dolibarr par métier (restaurant, supérette, cabinet dentaire…).
     * Même code Dolibarr partagé ; chaque gamme a son modèle (base + documents), ses formules et ses réglages,
     * et apparaît comme un produit séparé dans l'admin central (API : /api/admin/<gamme>/...).
     *  - template_db  : base modèle copiée pour chaque nouveau client
     *  - template_dir : documents/ (modèles de documents) et spares/ (bases de réserve) du modèle
     *  - source_dir   : instance dont on copie les réglages (php artisan dolisaas:template --gamme=...)
     *  - plans        : formules propres à la gamme (sinon les formules par défaut ci-dessous)
     * Nouvelle gamme : l'ajouter ici, lancer dolisaas:template --gamme=<clé>, puis l'ajouter dans l'admin central.
     */
    'gammes' => [
        'resto' => [
            'name' => '01Resto',
            'desc' => 'Restaurant : caisse, cuisine et facturation en ligne',
            'template_db' => env('DOLISAAS_TEMPLATE_DB', 'dolisaas_template'),
            'template_dir' => storage_path('app/template'),
            'source_dir' => env('DOLISAAS_SOURCE_DIR', '/var/www/html/MisterGosto'),
        ],
        // 'superette' => [
        //     'name' => '01Superette',
        //     'desc' => 'Supérette : caisse, stock et facturation',
        //     'template_db' => 'dolisaas_template_superette',
        //     'template_dir' => storage_path('app/template-superette'),
        //     'source_dir' => env('DOLISAAS_SUPERETTE_SOURCE_DIR'),
        // ],
    ],

    // Compte MySQL qui crée et supprime les bases et utilisateurs des instances
    'db' => [
        'host' => env('DOLISAAS_DB_HOST', 'localhost'),
        'port' => (int) env('DOLISAAS_DB_PORT', 3306),
        'socket' => env('DOLISAAS_DB_SOCKET', env('DB_SOCKET')),
        'admin_user' => env('DOLISAAS_DB_ADMIN_USER'),
        'admin_password' => env('DOLISAAS_DB_ADMIN_PASSWORD'),
        // préfixe des bases et utilisateurs MySQL des instances
        'prefix' => 'dolisaas_',
    ],

    'scheme' => env('DOLISAAS_SCHEME', 'https'),
    'base_domain' => env('DOLISAAS_BASE_DOMAIN', 'localhost'),
    'port' => env('DOLISAAS_PORT'),
    // sous-domaines réservés (ne peuvent pas être attribués à un client)
    'reserved' => ['spare', 'www', 'admin', 'api', 'mail', 'app', 'demo', 'template', 'modele', 'static', 'cdn', 'ftp', 'smtp', 'support'],

    /*
     * Formules. null = illimité.
     *  - max_users     : utilisateurs Dolibarr actifs (limite native $dolibarr_main_limit_users)
     *  - modules_admin : le client peut activer d'autres modules (Accueil › Configuration › Modules)
     */
    'plans' => [
        'essentiel' => [
            'name' => 'Essentiel',
            'tagline' => 'La caisse et la facturation, prêtes à l\'emploi.',
            'max_users' => 2,
            'modules_admin' => false,
        ],
        'pro' => [
            'name' => 'Pro',
            'tagline' => 'Toute la gestion, sans limite.',
            'max_users' => null,
            'modules_admin' => true,
        ],
    ],

    // essai gratuit à la création
    'trial_days' => (int) env('DOLISAAS_TRIAL_DAYS', 14),
    'trial_plan' => 'pro',
    // après l'échéance : instance accessible encore N jours (bandeau), puis bloquée jusqu'au renouvellement
    'grace_days' => 3,

    'vendor_name' => env('DOLISAAS_VENDOR', '01Solutions'),
    'vendor_url' => env('DOLISAAS_VENDOR_URL', 'http://localhost/dolidz-site/'),
    'vendor_whatsapp' => env('DOLISAAS_VENDOR_WHATSAPP'),
    // rappels d'échéance au client : J-7, J-3, J-1, jour J
    'reminder_days' => [7, 3, 1, 0],
    // « à renouveler » dans l'admin : échéance dans moins de N jours
    'expiring_days' => 7,
];
