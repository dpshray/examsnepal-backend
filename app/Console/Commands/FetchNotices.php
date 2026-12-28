<?php

namespace App\Console\Commands;

use App\Services\Notices\NoticeFetcher;
use Illuminate\Console\Command;

class FetchNotices extends Command
{
    protected $signature = 'notices:fetch
        {source?* : Source id(s); omit with --all to run every fetchable source}
        {--all : Run all active non-manual sources}
        {--dry-run : Parse and print items without saving anything}';

    protected $description = 'Disabled: Notices feature has been retired';

    public function handle(NoticeFetcher $fetcher): int
    {
        $this->error('Notices feature is retired - notices:fetch is disabled.');

        return self::FAILURE;
    }
}
