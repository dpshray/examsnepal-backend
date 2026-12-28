<?php

namespace Tests\Feature\Notices;

use App\Models\Notice;
use App\Models\NoticeSubscription;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class NoticeApiTest extends NoticeDatabaseTestCase
{
    private function notice(array $attributes = []): Notice
    {
        static $n = 0;
        $n++;

        return Notice::create(array_replace([
            'category' => 'loksewa',
            'sub_category' => 'federal_psc',
            'organization' => 'Public Service Commission',
            'title_original' => "सूचना {$n}",
            'title_en' => "PSC Notice {$n}",
            'source_url' => "https://psc.gov.np/category/notice/{$n}",
            'content_hash' => hash('sha256', (string) $n.Str::random()),
            'published_date_ad' => today()->subDays($n % 30),
            'notice_type' => 'vacancy',
            'status' => 'published',
        ], $attributes));
    }

    public function test_retired_public_and_admin_notice_routes_are_not_registered(): void
    {
        $noticeRoutes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->filter(fn (string $uri) => str_contains(strtolower($uri), 'notice'))
            ->values()
            ->all();

        $this->assertSame([], $noticeRoutes);
    }

    public function test_retired_public_notice_endpoints_return_404(): void
    {
        $notice = $this->notice();

        $this->getJson('/api/free/notices')->assertNotFound();
        $this->getJson('/api/free/notices/home')->assertNotFound();
        $this->getJson('/api/free/notices/meta')->assertNotFound();
        $this->getJson('/api/free/notices/sitemap')->assertNotFound();
        $this->getJson("/api/free/notices/{$notice->slug}")->assertNotFound();
        $this->postJson("/api/free/notices/{$notice->slug}/report", ['message' => 'Deadline is wrong'])->assertNotFound();
        $this->postJson('/api/free/notices/subscribe', ['email' => 'a@example.com'])->assertNotFound();
        $this->get('/api/free/notices/unsubscribe/fake-token')->assertNotFound();
        $this->postJson('/api/notices/subscribe-push', ['categories' => ['loksewa']])->assertNotFound();
    }

    public function test_retired_admin_notice_endpoints_return_404(): void
    {
        $this->withoutMiddleware([\Illuminate\Auth\Middleware\Authenticate::class, \App\Http\Middleware\CheckUserRole::class, \App\Http\Middleware\AuthenticateApi::class]);

        $notice = $this->notice();
        $source = $this->makeSource();

        $this->getJson('/api/admin/notices')->assertNotFound();
        $this->getJson('/api/admin/notices/stats')->assertNotFound();
        $this->getJson('/api/admin/notices/meta')->assertNotFound();
        $this->postJson("/api/admin/notices/{$notice->id}/re-enrich")->assertNotFound();
        $this->postJson("/api/admin/notices/{$notice->id}/approve")->assertNotFound();
        $this->postJson("/api/admin/notices/{$notice->id}/facebook")->assertNotFound();
        $this->getJson('/api/admin/notice-sources')->assertNotFound();
        $this->postJson("/api/admin/notice-sources/{$source->id}/fetch-now")->assertNotFound();
        $this->postJson("/api/admin/notice-sources/{$source->id}/test-fetch")->assertNotFound();
        $this->getJson('/api/admin/notice-fetch-logs')->assertNotFound();
        $this->getJson('/api/admin/notice-reports')->assertNotFound();
    }

    public function test_archive_command_is_disabled_and_preserves_existing_records(): void
    {
        $old = $this->notice(['application_deadline_ad' => today()->subDays(31)]);
        $recent = $this->notice(['application_deadline_ad' => today()->subDays(5)]);

        $this->artisan('notices:archive')->assertSuccessful();

        $this->assertSame('published', $old->fresh()->status);
        $this->assertSame('published', $recent->fresh()->status);
    }

    public function test_preserved_notice_models_still_work(): void
    {
        $sub = new NoticeSubscription(['categories' => ['entrance'], 'exam_tags' => ['mds-entrance']]);
        $this->assertTrue($sub->matches(new Notice(['category' => 'entrance', 'exam_tags' => ['mds-entrance', 'md-ms-entrance']])));
        $this->assertFalse($sub->matches(new Notice(['category' => 'entrance', 'exam_tags' => ['mbbs-cee']])));
    }
}
