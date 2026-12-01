<?php
// Only the phone API, and only for the origins listed in MOBILE_CORS_ORIGINS (empty in production: native apps do not need CORS;
// it exists so the app can be developed in a browser against a local server).
return [
    'paths' => ['api/mobile/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_CORS_ORIGINS', ''))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Request-Id'],
    'max_age' => 600,
    'supports_credentials' => false,
];
