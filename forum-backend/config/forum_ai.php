<?php

return [
    'base_url' => env('FORUM_AI_BASE_URL'),
    'api_key' => env('FORUM_AI_API_KEY'),
    'moderation_path' => env('FORUM_AI_MODERATION_PATH', 'moderate'),
    'model' => env('FORUM_AI_MODEL'),
    'timeout' => (int) env('FORUM_AI_TIMEOUT', 20),
    'max_comments' => (int) env('FORUM_AI_MAX_COMMENTS', 250),
];
