<?php

// Configuration de la passerelle Mobile Money / Agrégateur (story US-05).
// Les valeurs sensibles viennent uniquement du fichier .env, jamais du dépôt.
return [
    // fake | fedapay | mtn_sandbox
    'driver' => env('MOMO_DRIVER', 'fake'),
    'environment' => env('MOMO_ENVIRONMENT', 'sandbox'),
    'base_url' => env('MOMO_BASE_URL'),

    // Agrégateur FedaPay (recommandé pour couvrir MTN, Moov, etc.)
    'secret_key' => env('FEDAPAY_SECRET_KEY'),
    'default_mode' => env('FEDAPAY_MODE', 'mtn_open'), // mtn_open | moov_open
    'country' => env('FEDAPAY_COUNTRY', 'bj'),

    // Paramètres API opérateur direct (MTN MoMo Collections) si retenu ultérieurement
    'api_user' => env('MOMO_API_USER'),
    'api_key' => env('MOMO_API_KEY'),
    'subscription_key' => env('MOMO_SUBSCRIPTION_KEY'),

    'callback_url' => env('MOMO_CALLBACK_URL'),
    'webhook_secret' => env('MOMO_WEBHOOK_SECRET'),
    'currency' => env('MOMO_CURRENCY', 'XOF'),
    'timeout' => (int) env('MOMO_TIMEOUT', 15),
    'polling_delays_minutes' => [1, 5, 15],
];
