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
        'base_url' => env('RNC_LOOKUP_BASE_URL', 'https://rnc.megaplus.com.do'),
        'timeout' => (int) env('RNC_LOOKUP_TIMEOUT', 5),
        'cache_days' => (int) env('RNC_LOOKUP_CACHE_DAYS', 30),
        'enforce_verification' => filter_var(env('RNC_LOOKUP_ENFORCE_VERIFICATION', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'mseller' => [
        'environment' => env('MSELLER_ENVIRONMENT', 'TesteCF'),
        'base_url' => env('MSELLER_BASE_URL', 'https://ecf.api.mseller.app'),
        'sellernet_url' => env('SELLERNET_BASE_URL', 'http://127.0.0.1:8080'),
        'email' => env('MSELLER_EMAIL'),
        'password' => env('MSELLER_PASSWORD'),
        'api_key' => env('MSELLER_API_KEY'),
        'webhook_secret' => env('MSELLER_WEBHOOK_SECRET'),
        'timeout' => (int) env('MSELLER_TIMEOUT', 15),
        'pos_sync_timeout' => (int) env('MSELLER_POS_SYNC_TIMEOUT', 6),
        'enabled' => filter_var(env('MSELLER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'validate_before_send' => filter_var(env('MSELLER_VALIDATE_BEFORE_SEND', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'sellernet' => [
        'base_url' => env('SELLERNET_BASE_URL', 'http://127.0.0.1:8080'),
        'email' => env('SELLERNET_EMAIL', 'ecf@glpcontrol.local'),
        'password' => env('SELLERNET_PASSWORD', 'ChangeThisStrongPassword!2026'),
        'api_key_testecf' => env('SELLERNET_API_KEY_TESTECF', 'glp_testecf_key_2026'),
        'api_key_certecf' => env('SELLERNET_API_KEY_CERTECF', 'glp_certecf_key_2026'),
        'api_key_ecf' => env('SELLERNET_API_KEY_ECF', 'glp_prod_ecf_key_2026'),
        'webhook_secret' => env('SELLERNET_WEBHOOK_SECRET', 'whsec_local_sellernet_secret_2026'),
        'env_webhook_secret' => env('SELLERNET_WEBHOOK_SECRET'),
    ],

    'zarelafact' => [
        'provider' => env('ECF_PROVIDER', 'mseller'),
        'enabled' => filter_var(env('ZARELAFACT_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'environment' => env('ZARELAFACT_ENVIRONMENT', 'testecf'),
        'base_url' => env('ZARELAFACT_BASE_URL', 'https://api.zarelafact.com/partner/v1'),
        'partner_key' => env('ZARELAFACT_PARTNER_KEY'),
        'fiscal_account_id' => env('ZARELAFACT_FISCAL_ACCOUNT_ID'),
        'browser_origin' => env('ZARELAFACT_BROWSER_ORIGIN', env('APP_URL', 'http://localhost')),
        'timeout' => (int) env('ZARELAFACT_TIMEOUT', 20),
        'validate_before_send' => filter_var(env('ZARELAFACT_VALIDATE_BEFORE_SEND', true), FILTER_VALIDATE_BOOLEAN),
    ],

];
