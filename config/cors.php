<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    // Bearer tokens, never cookies. Restrict origins in production via CORS_ALLOWED_ORIGINS.
    'allowed_origins' => array_filter(explode(',', env('CORS_ALLOWED_ORIGINS', env('APP_ENV') === 'production' ? '' : '*'))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
