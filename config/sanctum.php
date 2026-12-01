<?php
// Mobile app tokens only. 'guard' is empty on purpose: a web session cookie must never authenticate an API request.
return [
    'stateful' => [],
    'guard' => [],
    'expiration' => (int) env('MOBILE_TOKEN_DAYS', 30) * 1440, // minutes; the middleware slides it forward on use
    'token_prefix' => 'mdb_',
    'middleware' => [],
];
