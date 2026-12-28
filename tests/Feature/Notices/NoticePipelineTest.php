<?php

namespace Tests\Feature\Notices;

use App\Jobs\EnrichNoticeJob;
use App\Jobs\FetchNoticeSourceJob;
use App\Jobs\NotifyNoticeSubscribersJob;
use App\Models\Notice;
use App\Models\NoticeFetchLog;
use App\Models\NoticeSubscription;
use App\Services\Notices\Enrichment\NoticeEnricher;
use App\Services\Notices\NoticeFetcher;
use App\Services\Notices\NoticePublisher;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

class NoticePipelineTest extends NoticeDatabaseTestCase
{
    public function test_config_switches_are_hardcoded_off(): void
    {
        $config = require base_path('config/notices.php');

        $this->assertFalse($config['enabled']);
        $this->assertFalse($config['fetch_enabled']);
        $this->assertFalse($config['autopublish_enabled']);
        $this->assertFalse($config['notifications_enabled']);
        $this->assertFalse($config['social_enabled']);
    }

    public function test_schedule_contains_no_notices_tasks_or_worker_and_preserves_other_tasks(): void
    {
        $commands = collect(app(Schedule::class)->events())
            ->map(fn ($event) => $event->command)
            ->all();

        foreach ($commands as $command) {
            $this->assertStringNotContainsString('notices:dispatch', $command);
            $this->assertStringNotContainsString('notices:archive', $command);
            $this->assertStringNotContainsString('notices:digest', $command);
            $this->assertStringNotContainsString("--queue='notices'", $command);
            $this->assertStringNotContainsString('--queue=notices', $command);
        }

        $joined = implode("\n", $commands);
        $this->assertStringContainsString('stats:refresh-public', $joined);
        $this->assertStringContainsString('subscriptions:reconcile-payments', $joined);
        $this->assertStringContainsString('frontend:flush-cache', $joined);
        $this->assertStringContainsString('mcq:score-seo', $joined);
        $this->assertStringContainsString('marketing:sync-payment-events', $joined);
        $this->assertStringContainsString('marketing:detect-lifecycle-events', $joined);
        $this->assertStringContainsString('marketing:refresh-metrics', $joined);
        $this->assertStringContainsString('marketing:run-automations', $joined);
        $this->assertStringContainsString('marketing:dispatch', $joined);
    }

    public function test_notice_commands_are_disabled_and_dispatch_no_jobs_or_mail(): void
    {
        Queue::fake();
        Http::fake();
        Mail::fake();

        $source = $this->makeSource();
        NoticeSubscription::create([
            'email' => 'student@example.com',
            'channel' => 'email',
            'is_active' => true,
        ]);

        $this->artisan('notices:dispatch')->assertSuccessful();
        $this->artisan('notices:archive')->assertSuccessful();
        $this->artisan('notices:digest')->assertSuccessful();
        $this->artisan('notices:fetch', ['--all' => true])->assertFailed();
        $this->artisan('notices:enrich-published')->assertFailed();
        $this->artisan('notices:ai-compare')->assertFailed();

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertSame(0, NoticeFetchLog::count());
        $this->assertNull($source->fresh()->last_fetched_at);
    }

    public function test_notice_fetcher_is_disabled(): void
    {
        Queue::fake();
        Http::fake();

        $source = $this->makeSource();
        $fetcher = app(NoticeFetcher::class);

        try {
            $fetcher->run($source);
            $this->fail('Expected NoticeFetcher::run() to throw when retired.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('retired', $e->getMessage());
        }

        try {
            $fetcher->preview($source);
            $this->fail('Expected NoticeFetcher::preview() to throw when retired.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('retired', $e->getMessage());
        }

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame(0, NoticeFetchLog::count());
    }

    public function test_notice_publisher_is_disabled_and_never_queues_notifications(): void
    {
        Queue::fake();
        $source = $this->makeSource();
        $notice = Notice::create([
            'source_id' => $source->id,
            'category' => 'loksewa',
            'organization' => 'PSC',
            'title_original' => 'सूचना',
            'title_en' => 'PSC Notice',
            'source_url' => 'https://psc.gov.np/notice/1',
            'content_hash' => str_repeat('a', 64),
            'status' => 'pending',
        ]);

        $publisher = app(NoticePublisher::class);
        $this->assertFalse($publisher->canAutoPublish($notice));

        $publisher->publish($notice);
        $publisher->publishWithoutAi($notice);
        $publisher->afterEnrichment($notice);

        $this->assertSame('pending', $notice->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_retained_jobs_deserialize_cleanly_and_noop(): void
    {
        Queue::fake();
        Http::fake();
        Mail::fake();

        $source = $this->makeSource();
        $notice = Notice::create([
            'source_id' => $source->id,
            'category' => 'loksewa',
            'organization' => 'PSC',
            'title_original' => 'सूचना',
            'source_url' => 'https://psc.gov.np/notice/1',
            'content_hash' => str_repeat('b', 64),
            'status' => 'pending',
        ]);

        $fetchJob = unserialize(serialize(new FetchNoticeSourceJob($source->id)));
        $enrichJob = unserialize(serialize(new EnrichNoticeJob($notice->id, force: true)))->withFakeQueueInteractions();
        $notifyJob = unserialize(serialize(new NotifyNoticeSubscribersJob($notice->id)));

        $fetchJob->handle(app(NoticeFetcher::class));
        $enrichJob->handle(app(NoticeEnricher::class), app(NoticePublisher::class));
        $notifyJob->handle();

        $enrichJob->assertNotReleased();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertCount(0, $this->ai->calls);
        $this->assertSame(0, NoticeFetchLog::count());
        $this->assertSame('pending', $notice->fresh()->status);
    }
}
