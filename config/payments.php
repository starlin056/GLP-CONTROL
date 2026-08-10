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
        'instructions' => env('BANK_TRANSFER_INSTRUCTIONS'),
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
        'enabled' => env('PAYMENT_MAIL_ENABLED', false),
    ],
];
