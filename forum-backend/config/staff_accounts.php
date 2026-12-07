<?php

return [
    'accounts' => [
        'cpdo' => [
            'email' => env('FORUM_SEED_CPDO_EMAIL'),
            'password' => env('FORUM_SEED_CPDO_PASSWORD'),
        ],
        'reviewer' => [
            'email' => env('FORUM_SEED_REVIEWER_EMAIL'),
            'password' => env('FORUM_SEED_REVIEWER_PASSWORD'),
        ],
        'legislative' => [
            'email' => env('FORUM_SEED_LEGISLATIVE_EMAIL'),
            'password' => env('FORUM_SEED_LEGISLATIVE_PASSWORD'),
        ],
    ],
];
