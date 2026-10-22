<?php

return [
    'frontend_url' => env('USER_FRONTEND_URL', 'http://localhost:3000'),
    'origins' => explode(',', (string) env('USER_FRONTEND_ORIGINS', 'http://localhost:3000')),
    'passkey_rp_id' => env('USER_PASSKEY_RP_ID', 'localhost'),
    'reauth_seconds' => 600,
    'challenge_seconds' => 300,
    'token_days' => 30,
    'max_tokens' => 10,
    'token_abilities' => ['profile:read', 'vocabulary:read', 'vocabulary:write', 'examples:read', 'examples:write', 'history:read', 'history:write'],
];
