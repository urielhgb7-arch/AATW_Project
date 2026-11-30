<?php

// Configuration de la passerelle Mobile Money (story US-05).
// Les valeurs viennent du fichier .env, jamais du dépôt.
return [
    'driver' => env('MOMO_DRIVER', 'fake'), // fake | sandbox | production
    'base_url' => env('MOMO_BASE_URL'),
    'api_user' => env('MOMO_API_USER'),
    'api_key' => env('MOMO_API_KEY'),
    'subscription_key' => env('MOMO_SUBSCRIPTION_KEY'),
    'callback_url' => env('MOMO_CALLBACK_URL'),
    'currency' => env('MOMO_CURRENCY', 'XOF'),
];
