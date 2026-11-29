<?php

return [
    'upload_disk' => env('PRIVATE_UPLOAD_DISK', 'local'),
    'scanner' => env('UPLOAD_SCANNER'),
    'ai_url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
    'ai_token' => env('AI_SERVICE_TOKEN'),
    // Game Mode add-on (docs/game-module-architecture.md). Off by default for gradual rollout.
    'game_enabled' => (bool) env('GAME_ENABLED', false),
    // Levels can be published only after a second teacher or an administrator approves the curriculum mapping.
    'game_require_curriculum_signoff' => (bool) env('GAME_REQUIRE_CURRICULUM_SIGNOFF', true),
    // Log a warning when one profile earns more coins than this in a day (or over half of it at once).
    'game_daily_coin_alert' => (int) env('GAME_DAILY_COIN_ALERT', 400),
];
