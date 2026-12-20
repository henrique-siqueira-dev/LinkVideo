<?php

return [
    'masters' => [
        ['name' => 'João Lucas', 'email' => 'joaolucasdev182@gmail.com'],
        ['name' => 'Higor Salbonfim', 'email' => 'euhigorsalbonfim@gmail.com'],
    ],

    'master_password' => env('MASTER_PASSWORD'),

    'admin' => ['name' => 'Admin', 'email' => 'admin@linkvideo.com'],

    'admin_password' => env('ADMIN_PASSWORD'),

    'video_storage' => env('VIDEO_STORAGE', 'local'),

    'uploads' => [
        'video_max_mb' => (int) env('VIDEO_MAX_MB', 4096),

        'batch_max_mb' => (int) env('VIDEO_BATCH_MAX_MB', 4096),

        'cover_max_kb' => (int) env('COVER_MAX_KB', 5120),

        'chunk_mb' => (int) env('VIDEO_CHUNK_MB', 8),

        'video_extensions' => ['mp4', 'm4v', 'webm', 'mov'],
    ],

];
