<?php

return [
    'public_docs' => (bool) env('MOTOCARE_PUBLIC_DOCS', false),
    'reset_url' => env('MOTOCARE_RESET_URL', 'http://localhost:3000/reset-password'),
];
