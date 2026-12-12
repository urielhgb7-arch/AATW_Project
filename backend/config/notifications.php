<?php

// Configuration des notifications (stories US-06, US-29 et US-39).
// Les secrets viennent du fichier .env, jamais du dépôt.
return [

    /*
    |--------------------------------------------------------------------------
    | Liens du frontend
    |--------------------------------------------------------------------------
    |
    | Les e-mails renvoient vers l'application React (FRONTEND_URL), jamais
    | vers les routes protégées de l'API : un clic depuis la boîte mail ne
    | porte pas de jeton Sanctum et finirait en 401.
    |
    */
    'guardian_activation_url' => env('GUARDIAN_ACTIVATION_URL'),

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | SMS
    |--------------------------------------------------------------------------
    |
    | En développement et en recette, le driver "log" écrit le SMS dans les
    | logs au lieu de l'envoyer réellement : aucun crédit n'est consommé et
    | l'on peut vérifier le contenu des messages.
    |
    | Drivers disponibles : log | http
    |
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'from' => env('SMS_FROM', 'SCOLARITE'),
        'endpoint' => env('SMS_ENDPOINT'),
        'api_key' => env('SMS_API_KEY'),
        'timeout' => (int) env('SMS_TIMEOUT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | E-mail
    |--------------------------------------------------------------------------
    |
    | En local, Mailpit capte tous les messages sur le port SMTP 1025 et les
    | affiche sur http://localhost:8025. Les variables MAIL_* standard de
    | Laravel restent la source de vérité ; ce bloc ne sert qu'à rappeler le
    | réglage attendu par l'équipe.
    |
    */
    'mail' => [
        'mailer' => env('MAIL_MAILER', 'smtp'),
        'host' => env('MAIL_HOST', '127.0.0.1'),
        'port' => (int) env('MAIL_PORT', 1025),
        'from_address' => env('MAIL_FROM_ADDRESS', 'scolarite@example.test'),
        'from_name' => env('MAIL_FROM_NAME', 'Scolarité'),
    ],

];
