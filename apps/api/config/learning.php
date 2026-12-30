<?php

return [
    'upload_disk' => env('PRIVATE_UPLOAD_DISK', 'local'),
    'scanner' => env('UPLOAD_SCANNER'),
    // Largest lesson video a teacher can upload, in MB (the server's own upload limit applies too). YouTube links have no limit.
    'video_max_mb' => (int) env('VIDEO_MAX_MB', 200),
    'ai_url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
    'ai_token' => env('AI_SERVICE_TOKEN'),
    // Math tutor (app/Domain/Tutor). Provider "gemini" or "anthropic"; without that provider's key it answers
    // from the textbooks only.
    'tutor_provider' => env('TUTOR_PROVIDER', 'gemini'),
    'gemini_key' => env('GEMINI_API_KEY'),
    // Tried in order; the next one is used when a model is busy, rate-limited or unavailable.
    'gemini_models' => env('GEMINI_MODELS', 'gemini-3.8-flash,gemini-3.5-flash,gemini-3.1-flash-lite'),
    'gemini_model_seconds' => (int) env('GEMINI_MODEL_SECONDS', 30),
    'gemini_thinking' => env('GEMINI_THINKING', 'low'),
    // Deeper reasoning for questions with numbers to calculate or solve, so the working is checked ("medium" balances
    // accuracy and speed; problems the system already solved exactly use the quick level).
    'gemini_thinking_solve' => env('GEMINI_THINKING_SOLVE', 'medium'),
    // Translating an answer needs little reasoning, so it uses a light level for speed.
    'gemini_thinking_translate' => env('GEMINI_THINKING_TRANSLATE', 'low'),
    // Google Search for questions the textbooks and question bank can't answer: auto (only then), always or off.
    'tutor_web_search' => env('TUTOR_WEB_SEARCH', 'auto'),
    'tutor_web_search_below' => (float) env('TUTOR_WEB_SEARCH_BELOW', 3),
    'gemini_total_seconds' => (int) env('GEMINI_TOTAL_SECONDS', 120),
    'anthropic_key' => env('ANTHROPIC_API_KEY'),
    'tutor_model' => env('TUTOR_MODEL', 'claude-opus-5-5'),
    'tutor_effort' => env('TUTOR_EFFORT', 'medium'),
    // Public sign-up from the home page (student + parent together). Families join this institution (default: the first).
    'registration_enabled' => (bool) env('REGISTRATION_ENABLED', true),
    'registration_institution' => env('REGISTRATION_INSTITUTION_ID'),
    // Bank account shown on the subscription checkout page (app/Domain/Subscriptions.php). Until the account number is
    // set, families are asked to contact the teacher on WhatsApp for the details.
    // Lock learning for students whose subscription has expired (app/Http/Middleware/EnsureActiveSubscription.php).
    'subscription_lock' => (bool) env('SUBSCRIPTION_LOCK', true),
    'bank_transfer' => [
        'bank_name' => env('BANK_NAME'),
        'branch' => env('BANK_BRANCH'),
        'account_name' => env('BANK_ACCOUNT_NAME'),
        'account_number' => env('BANK_ACCOUNT_NUMBER'),
    ],
    // Game Mode add-on (docs/game-module-architecture.md). Off by default for gradual rollout.
    'game_enabled' => (bool) env('GAME_ENABLED', false),
    // Levels can be published only after a second teacher or an administrator approves the curriculum mapping.
    'game_require_curriculum_signoff' => (bool) env('GAME_REQUIRE_CURRICULUM_SIGNOFF', true),
    // Log a warning when one profile earns more coins than this in a day (or over half of it at once).
    'game_daily_coin_alert' => (int) env('GAME_DAILY_COIN_ALERT', 400),
];
