<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Retained as a no-op so existing queued/failed payloads can still be deserialized
 * safely while the Notices feature is retired.
 */
class NotifyNoticeSubscribersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $noticeId)
    {
        $this->onConnection(config('notices.queue_connection'));
        $this->onQueue(config('notices.queue'));
    }

    public function handle(): void
    {
        // Notices feature is retired; do not send push notifications or social posts.
    }
}
