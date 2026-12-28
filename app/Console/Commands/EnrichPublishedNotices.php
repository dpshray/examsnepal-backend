<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class EnrichPublishedNotices extends Command
{
    protected $signature = 'notices:enrich-published
        {--limit=100 : Most notices to queue in this run (newest first)}
        {--dry-run : List what would be queued without queuing anything}';

    protected $description = 'Disabled: Notices feature has been retired';

    public function handle(): int
    {
        $this->error('Notices feature is retired - notices:enrich-published is disabled.');

        return self::FAILURE;
    }
}
