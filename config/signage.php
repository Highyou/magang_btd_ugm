<?php

return [
    'driver' => env('SIGNAGE_DRIVER', 'fake'),

    'xibo' => [
        'base_url' => rtrim((string) env('XIBO_BASE_URL', 'http://localhost:8081'), '/'),
        'client_id' => (string) env('XIBO_CLIENT_ID', ''),
        'client_secret' => (string) env('XIBO_CLIENT_SECRET', ''),
        'timeout' => (int) env('XIBO_TIMEOUT', 30),
        'image_duration_seconds' => (int) env('XIBO_IMAGE_DURATION_SECONDS', 10),
        'token_cache_key' => 'signage:xibo:access_token',
    ],
];
