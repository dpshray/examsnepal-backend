<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SendNoticeDigest extends Command
{
    protected $signature = 'notices:digest';

    protected $description = 'Disabled: Notices feature has been retired';

    public function handle(): int
    {
        $this->warn('Notices feature is retired - notices:digest is disabled.');

        return self::SUCCESS;
    }
}
