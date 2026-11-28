<?php

return [
    'upload_disk' => env('PRIVATE_UPLOAD_DISK', 'local'),
    'scanner' => env('UPLOAD_SCANNER'),
    'ai_url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
    'ai_token' => env('AI_SERVICE_TOKEN'),
    // Game Mode add-on (docs/game-module-architecture.md). Off by default for gradual rollout.
    'game_enabled' => (bool) env('GAME_ENABLED', false),
];
