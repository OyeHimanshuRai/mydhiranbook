<?php
return [
    'api_version' => 'v1',
    // Apps older than this get 426 app_update_required (bump it when an API change cannot stay backward compatible).
    'min_app_version' => env('MOBILE_MIN_APP_VERSION', '0.0.0'),
    'token_days' => (int) env('MOBILE_TOKEN_DAYS', 30),
];
