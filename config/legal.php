<?php

return [
    'operator_name' => env('LEGAL_OPERATOR_NAME', env('APP_NAME', 'GLP Control')),
    'tax_id' => env('LEGAL_OPERATOR_TAX_ID'),
    'address' => env('LEGAL_OPERATOR_ADDRESS'),
    'country' => env('LEGAL_OPERATOR_COUNTRY', 'República Dominicana'),
    'contact_email' => env('LEGAL_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'soporte@funtrekrd.com')),
    'security_email' => env('LEGAL_SECURITY_EMAIL', env('MAIL_FROM_ADDRESS', 'soporte@funtrekrd.com')),
    'effective_date' => env('LEGAL_EFFECTIVE_DATE', '2026-07-31'),
    'version' => env('LEGAL_POLICY_VERSION', '1.0'),
];
