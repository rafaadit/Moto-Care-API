<?php

return [
    'public_docs' => (bool) env('MOTOCARE_PUBLIC_DOCS', false),
    'reset_url' => env('MOTOCARE_RESET_URL', rtrim(env('APP_URL', 'http://localhost:8000'), '/').'/reset-password'),
];
