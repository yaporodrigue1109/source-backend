<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'wave' => [
        'launch_url' => env('WAVE_LAUNCH_URL', 'https://api.wave.com/v1/checkout/sessions'),
        'api_key' => env('WAVE_API_KEY'),
        'api_signature_secret' => env('WAVE_API_SIGNATURE_SECRET'),
        'webhook_secret' => env('WAVE_WEBHOOK_SECRET'),
    ],

    'orange_money' => [
        'api_url' => env('OM_API_URL'),
        'consumer_key' => env('OM_CONSUMER_KEY'),
        'consumer_secret' => env('OM_CONSUMER_SECRET'),
        'merchant_key' => env('OM_MERCHANT_KEY'),
        'notif_url' => env('OM_NOTIF_URL'),
        'return_url' => env('OM_RETURN_URL'),
        'cancel_url' => env('OM_RETURN_URL'),
    ],

];
