<?php

namespace App\Services\Notices;

use App\Models\NoticeFetchLog;
use App\Models\NoticeSource;
use App\Services\Notices\Adapters\AdapterFactory;
use RuntimeException;

class NoticeFetcher
{
    public function __construct(
        private readonly AdapterFactory $adapters,
        private readonly NoticeIngestor $ingestor,
        private readonly NoticePublisher $publisher,
    ) {}

    /**
     * Disabled: Notices feature has been retired.
     */
    public function preview(NoticeSource $source): array
    {
        throw new RuntimeException('The Notices feature has been retired.');
    }

    /**
     * Disabled: Notices feature has been retired.
     */
    public function run(NoticeSource $source): NoticeFetchLog
    {
        throw new RuntimeException('The Notices feature has been retired.');
    }
}
