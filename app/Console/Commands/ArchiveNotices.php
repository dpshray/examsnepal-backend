<?php

namespace App\Console\Commands;

use App\Services\Notices\NoticePublisher;
use Illuminate\Console\Command;

class ArchiveNotices extends Command
{
    protected $signature = 'notices:archive';

    protected $description = 'Disabled: Notices feature has been retired';

    public function handle(NoticePublisher $publisher): int
    {
        $this->warn('Notices feature is retired - notices:archive is disabled.');

        return self::SUCCESS;
    }
}
