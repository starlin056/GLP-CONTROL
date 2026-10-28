<?php

return [
    'force_https' => env('SECURITY_FORCE_HTTPS', true),
    'content_security_policy' => env('SECURITY_CSP_ENABLED', true),
    'hsts' => env('SECURITY_HSTS_ENABLED', true),
    'payment_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SECURITY_PAYMENT_ORIGINS', 'https://api.zarelafact.com,https://zarelafact.com'))
    ))),
    'passwords' => [
        'check_compromised' => (bool) env('SECURITY_PASSWORD_COMPROMISED_CHECK', false),
        'temporary_lifetime_hours' => (int) env('SECURITY_TEMP_PASSWORD_HOURS', 24),
    ],
    'mfa' => [
        'required' => (bool) env('SECURITY_MFA_REQUIRED', true),
        'session_lifetime_minutes' => (int) env('SECURITY_MFA_SESSION_MINUTES', 30),
        'device_remember_enabled' => (bool) env('SECURITY_MFA_DEVICE_REMEMBER_ENABLED', true),
        'device_remember_days' => (int) env('SECURITY_MFA_DEVICE_REMEMBER_DAYS', 30),
        'required_roles' => ['owner', 'admin', 'supervisor'],
        'required_permissions' => [
            'purchases.approve',
            'cash.approve',
            'invoice_control.authorize',
            'users.assign_role',
        ],
    ],
    'uploads' => [
        'scan_required' => (bool) env('SECURITY_UPLOAD_SCAN_REQUIRED', false),
        'pdf_requires_scanner' => (bool) env('SECURITY_UPLOAD_PDF_REQUIRES_SCANNER', true),
        'clamav_host' => env('SECURITY_CLAMAV_HOST'),
        'clamav_port' => (int) env('SECURITY_CLAMAV_PORT', 3310),
        'scanner_timeout_seconds' => (int) env('SECURITY_UPLOAD_SCAN_TIMEOUT', 10),
        'max_image_pixels' => (int) env('SECURITY_UPLOAD_MAX_IMAGE_PIXELS', 20000000),
        'checkout_max_total_bytes' => (int) env('SECURITY_CHECKOUT_MAX_TOTAL_BYTES', 262144000),
        'checkout_max_email_bytes' => (int) env('SECURITY_CHECKOUT_MAX_EMAIL_BYTES', 15728640),
    ],
    'audit' => [
        'hmac_key' => env('SECURITY_AUDIT_HMAC_KEY', env('APP_KEY')),
        'log_channel' => env('SECURITY_LOG_CHANNEL', 'security'),
        'external_logging_required' => (bool) env('SECURITY_EXTERNAL_LOGGING_REQUIRED', false),
    ],
];
