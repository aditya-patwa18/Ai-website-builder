<?php

return [
    'provider' => env('AI_PROVIDER', 'gemini'),
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
    ],
    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'),
    ],
    'max_concurrency' => (int) env('AI_MAX_CONCURRENCY', 4),
    'google_search' => [
        'api_key' => env('GOOGLE_SEARCH_API_KEY'),
        'cx' => env('GOOGLE_SEARCH_CX'),
    ],
    'jwt_secret' => env('JWT_SECRET', env('APP_KEY', 'fallback_secret')),
];
