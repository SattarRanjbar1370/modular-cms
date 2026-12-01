<?php

namespace App\Console\Commands;

use App\Services\ContentService;
use Illuminate\Console\Command;

class PublishScheduledContent extends Command
{
    protected $signature = 'content:publish-scheduled {--limit=100 : Maximum number of items to publish}';

    protected $description = 'Publish scheduled posts and pages atomically.';

    public function handle(ContentService $content): int
    {
        $published = $content->publishScheduled(max(1, (int) $this->option('limit')));
        $this->info("Published {$published} scheduled content item(s).");

        return self::SUCCESS;
    }
}
