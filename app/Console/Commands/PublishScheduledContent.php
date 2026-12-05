<?php

namespace App\Console\Commands;

use App\Services\ContentService;
use Illuminate\Console\Command;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Maintenance\MaintenanceException;

class PublishScheduledContent extends Command
{
    protected $signature = 'content:publish-scheduled {--limit=100 : Maximum number of items to publish}';

    protected $description = 'Publish scheduled posts and pages atomically.';

    public function handle(ContentService $content, MaintenanceCoordinator $maintenance): int
    {
        try {
            $lease = $maintenance->beginWrite();
        } catch (MaintenanceException) {
            $this->warn('The CMS is temporarily unavailable for maintenance.');

            return self::FAILURE;
        }
        try {
            $published = $content->publishScheduled(max(1, (int) $this->option('limit')));
        } finally {
            $lease->release();
        }
        $this->info("Published {$published} scheduled content item(s).");

        return self::SUCCESS;
    }
}
