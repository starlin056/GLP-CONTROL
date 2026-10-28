<?php

return [
    'currency' => 'DOP',
    'order_expiration_hours' => (int) env('PAYMENT_ORDER_EXPIRATION_HOURS', 72),

    'bank_transfer' => [
        'enabled' => env('BANK_TRANSFER_ENABLED', true),
        'bank_name' => env('BANK_TRANSFER_BANK_NAME'),
        'account_holder' => env('BANK_TRANSFER_ACCOUNT_HOLDER'),
        'account_type' => env('BANK_TRANSFER_ACCOUNT_TYPE'),
        'account_number' => env('BANK_TRANSFER_ACCOUNT_NUMBER'),
        'identity' => env('BANK_TRANSFER_IDENTITY'),
        'phone' => env('BANK_TRANSFER_PHONE'),
        'email' => env('BANK_TRANSFER_EMAIL'),
        'instructions' => env('BANK_TRANSFER_INSTRUCTIONS'),
    ],

    'paypal' => [
        'enabled' => env('PAYPAL_ENABLED', false),
        'mode' => env('PAYPAL_MODE', 'sandbox'),
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        'api_base' => env('PAYPAL_MODE', 'sandbox') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com',
        'timeout' => (int) env('PAYPAL_TIMEOUT', 20),
    ],

    'cardnet' => [
        'enabled' => env('CARDNET_ENABLED', false),
        'certified' => env('CARDNET_CERTIFIED', false),
        'integration_ready' => env('CARDNET_INTEGRATION_READY', false),
        'environment' => env('CARDNET_ENVIRONMENT', 'sandbox'),
        'merchant_id' => env('CARDNET_MERCHANT_ID'),
        'terminal_id' => env('CARDNET_TERMINAL_ID'),
        'endpoint' => env('CARDNET_ENDPOINT'),
        'api_key' => env('CARDNET_API_KEY'),
        'webhook_secret' => env('CARDNET_WEBHOOK_SECRET'),
    ],

    'mail' => [
        'enabled' => env('PAYMENT_MAIL_ENABLED', true),
    ],

    'admin_notification' => [
        'enabled' => env('LICENSE_NOTIFICATION_ADMIN_ENABLED', true),
        'email' => env('LICENSE_NOTIFICATION_ADMIN_EMAIL'),
        'name' => env('LICENSE_NOTIFICATION_ADMIN_NAME', 'Administración'),
    ],
];
