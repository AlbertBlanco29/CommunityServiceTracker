<?php

// Week 14: CORS is restricted to the Flutter Web origins listed in
// CORS_ALLOWED_ORIGINS (comma-separated) instead of '*'.

return [
    'paths' => [
        'api/*',
    ],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'CORS_ALLOWED_ORIGINS',
            'http://localhost:5050,http://127.0.0.1:5050'
        ))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'X-Automation-Attempt',
        'X-Test-Failure',
        'X-Requested-With',
    ],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 600,

    // Bearer tokens are used, not cookies.
    'supports_credentials' => false,
];
