<?php

$defaults = [
    'http://192.168.11.103:8081',
    'http://localhost:8081',
    'http://127.0.0.1:8081',
    'http://192.168.11.114:8081',
    'https://zackmesh.com'
];

return [
    // In production, set CORS_ALLOWED_ORIGINS to a comma-separated allowlist.
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', getenv('CORS_ALLOWED_ORIGINS') ?: implode(',', $defaults))
    ))),
];
