<?php

return [
    'max_body_length' => (int) env('CMS_CONTENT_MAX_BODY_LENGTH', 200000),
    'idempotency_ttl_hours' => (int) env('CMS_IDEMPOTENCY_TTL_HOURS', 24),
    'public_route_prefix' => env('CMS_CONTENT_PUBLIC_PREFIX', ''),
];
