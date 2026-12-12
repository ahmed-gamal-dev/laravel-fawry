<?php

declare(strict_types=1);

return [
    'environment' => env('FAWRY_ENVIRONMENT', 'sandbox'),
    'merchant_code' => env('FAWRY_MERCHANT_CODE', ''),
    'secure_key' => env('FAWRY_SECURE_KEY', ''),
    'currency' => env('FAWRY_CURRENCY', 'EGP'),
    'language' => env('FAWRY_LANGUAGE', 'en-gb'),
    'timeout' => env('FAWRY_TIMEOUT') !== null && env('FAWRY_TIMEOUT') !== ''
        ? (int) env('FAWRY_TIMEOUT') : 30,
    'connect_timeout' => env('FAWRY_CONNECT_TIMEOUT') !== null && env('FAWRY_CONNECT_TIMEOUT') !== ''
        ? (int) env('FAWRY_CONNECT_TIMEOUT') : 10,
    'base_url' => env('FAWRY_BASE_URL') ?: null,
];
