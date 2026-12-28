<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class DispatchNoticeFetches extends Command
{
    protected $signature = 'notices:dispatch';

    protected $description = 'Disabled: Notices feature has been retired';

    public function handle(): int
    {
        $this->warn('Notices feature is retired - notices:dispatch is disabled.');

        return self::SUCCESS;
    }
}
