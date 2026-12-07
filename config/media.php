<?php

return [
    'max_upload_mb' => (int) env('MEDIA_MAX_UPLOAD_MB', 20),
    'storage_quota_mb' => (int) env('MEDIA_STORAGE_QUOTA_MB', 2048),
    'thumbnail_edge' => 480,
    'allowed_mimes' => [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
    ],
];
