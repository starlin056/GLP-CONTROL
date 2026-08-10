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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'rnc_lookup' => [
        'base_url' => env('RNC_LOOKUP_BASE_URL', 'https://api-dgii.dominicantechnology.com'),
        'timeout' => (int) env('RNC_LOOKUP_TIMEOUT', 5),
        'cache_days' => (int) env('RNC_LOOKUP_CACHE_DAYS', 30),
        'enforce_verification' => filter_var(env('RNC_LOOKUP_ENFORCE_VERIFICATION', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'mseller' => [
        'environment' => env('MSELLER_ENVIRONMENT', 'TesteCF'),
        'base_url' => env('MSELLER_BASE_URL', 'https://ecf.api.mseller.app'),
        'email' => env('MSELLER_EMAIL'),
        'password' => env('MSELLER_PASSWORD'),
        'api_key' => env('MSELLER_API_KEY'),
        'timeout' => (int) env('MSELLER_TIMEOUT', 15),
        'enabled' => filter_var(env('MSELLER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'validate_before_send' => filter_var(env('MSELLER_VALIDATE_BEFORE_SEND', true), FILTER_VALIDATE_BOOLEAN),
    ],

];
