<?php

namespace Tests\Feature\Notices;

use App\Jobs\EnrichNoticeJob;
use App\Models\Notice;
use App\Services\Notices\Enrichment\NoticeEnricher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class NoticeBackfillTest extends NoticeDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function published(array $attributes = []): Notice
    {
        return Notice::create(array_replace([
            'category' => 'loksewa',
            'organization' => 'Public Service Commission',
            'title_original' => 'प्रथम श्रेणी विज्ञापन',
            'slug' => 'psc-notice-live',
            'source_url' => 'https://psc.gov.np/notice/'.Str::random(6),
            'content_hash' => hash('sha256', Str::random()),
            'notice_type' => 'other',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_enricher_is_disabled_and_makes_no_external_or_ai_calls(): void
    {
        $notice = $this->published();

        $result = app(NoticeEnricher::class)->enrich($notice, force: true);

        $this->assertFalse($result);
        $this->assertCount(0, $this->ai->calls);
        Http::assertNothingSent();
        $this->assertNull($notice->fresh()->enriched_at);
        $this->assertNull($notice->fresh()->summary_en);
    }

    public function test_backfill_command_is_disabled_and_queues_nothing(): void
    {
        Queue::fake();
        $this->published();

        $this->artisan('notices:enrich-published')->assertFailed();

        Queue::assertNothingPushed();
        Queue::assertNotPushed(EnrichNoticeJob::class);
    }
}
