<?php

return [
    'maintenance_path' => env('CMS_UPDATER_MAINTENANCE_PATH', storage_path('updater/maintenance.lock')),
    'github_owner' => env('CMS_UPDATER_GITHUB_OWNER', 'SattarRanjbar1370'),
    'github_repository' => env('CMS_UPDATER_GITHUB_REPOSITORY', 'modular-cms'),
    'cache_path' => env('CMS_UPDATER_CACHE_PATH', storage_path('updater/cache')),
    'operations_path' => env('CMS_UPDATER_OPERATIONS_PATH', storage_path('updater/operations')),
    'backup_path' => env('CMS_UPDATER_BACKUP_PATH', storage_path('updater/backups')),
    'cache_ttl_seconds' => (int) env('CMS_UPDATER_CACHE_TTL_SECONDS', 3600),
    'timeout_seconds' => (int) env('CMS_UPDATER_TIMEOUT_SECONDS', 10),
];
