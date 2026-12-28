<?php

namespace App\Jobs;

use App\Services\Notices\Enrichment\NoticeEnricher;
use App\Services\Notices\NoticePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Retained as a no-op so existing queued/failed payloads can still be deserialized
 * safely while the Notices feature is retired.
 */
class EnrichNoticeJob implements ShouldQueue
{
    use Queueable;

    // Waiting for the daily quota counts as an attempt, so bound by time
    // instead of attempt count.
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDays(7);
    }

    public int $maxExceptions = 4;

    public int $timeout = 240;

    // retryUntil() disables the attempt cap, so a job that keeps timing out
    // would be re-picked forever (until jobs.attempts, a tinyint, overflows
    // at 256 and blocks the whole queue). Fail it on the first timeout.
    public bool $failOnTimeout = true;

    public function __construct(public int $noticeId, public bool $force = false)
    {
        $this->onConnection(config('notices.queue_connection'));
        $this->onQueue(config('notices.queue'));
    }

    /** Retries are for transient API errors (429 / 5xx / network). */
    public function backoff(): array
    {
        return [60, 300, 1200];
    }

    public function handle(NoticeEnricher $enricher, NoticePublisher $publisher): void
    {
        // Notices feature is retired; do not enrich, publish, or re-release queued jobs.
    }
}
