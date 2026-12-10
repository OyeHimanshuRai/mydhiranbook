<?php
// Mobile app tokens only. 'guard' is empty on purpose: a web session cookie must never authenticate an API request.
return [
    'stateful' => [],
    'guard' => [],
    // null: Sanctum's expiration counts from token creation and would end active sessions on day N. Every token gets expires_at
    // at login (Mobile\AuthController) and MobileSession slides it forward on use, so idle tokens still die after token_days.
    'expiration' => null,
    'token_prefix' => 'mdb_',
    'middleware' => [],
];
