<?php

namespace Tests\Feature\Notices;

use App\Models\Notice;
use App\Services\Notices\FacebookNoticePoster;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NoticeFacebookTest extends NoticeDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\Illuminate\Auth\Middleware\Authenticate::class, \App\Http\Middleware\CheckUserRole::class, \App\Http\Middleware\AuthenticateApi::class]);
        Storage::fake('local');
        config([
            'notices.facebook.graph_version' => 'v23.0',
            'notices.facebook.page_id' => '123456',
            'notices.facebook.page_token' => 'page-token',
        ]);
    }

    private function notice(array $attributes = []): Notice
    {
        return Notice::create(array_replace([
            'category' => 'loksewa',
            'organization' => 'Public Service Commission',
            'title_original' => 'खरिदार पदको विज्ञापन सूचना',
            'source_url' => 'https://psc.gov.np/notice/1',
            'content_hash' => hash('sha256', Str::random()),
            'published_date_bs' => '2083-07-03',
            'notice_type' => 'vacancy',
            'status' => 'pending',
        ], $attributes));
    }

    public function test_admin_facebook_routes_return_404(): void
    {
        Http::fake();
        $notice = $this->notice();

        $this->post("/api/admin/notices/{$notice->id}/approve", [
            'post_to_facebook' => '1',
            'facebook_image' => UploadedFile::fake()->image('card.png', 1080, 1080),
        ])->assertNotFound();

        $this->post("/api/admin/notices/{$notice->id}/facebook")->assertNotFound();

        Http::assertNothingSent();
        $this->assertSame('pending', $notice->fresh()->status);
        $this->assertNull($notice->fresh()->facebook_post_id);
    }

    public function test_facebook_poster_service_is_disabled(): void
    {
        Http::fake();
        $notice = $this->notice(['status' => 'published']);
        $poster = app(FacebookNoticePoster::class);
        $poster->storeImage($notice, 'fake-png-bytes');

        $this->assertFalse(FacebookNoticePoster::configured());
        $this->assertFalse($poster->post($notice, 'Caption'));

        Http::assertNothingSent();
        $this->assertNull($notice->fresh()->facebook_post_id);
        $this->assertNull($notice->fresh()->facebook_error);
    }
}
