<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Public website stats (App\Services\PublicStats). Cached for 6h; refreshed
// every 4h so a visitor request never pays for the ~10s recompute.
Schedule::command('stats:refresh-public')->everyFourHours()->withoutOverlapping();

// Payments whose browser callback never arrived (tab closed, logged out, gateway timeout).
Schedule::command('subscriptions:reconcile-payments')->everyTenMinutes()->withoutOverlapping(15);

// Push content edits to the Vercel frontend, whose public pages are cached for days (App\Services\FrontendCache).
Schedule::command('frontend:flush-cache')->everyMinute()->withoutOverlapping();

// Re-score MCQ pages for indexing nightly so new/edited questions (and new
// duplicates) are picked up (App\Services\Seo\McqIndexability).
Schedule::command('mcq:score-seo')->dailyAt('03:15')->timezone('Asia/Kathmandu')->withoutOverlapping();

// Marketing funnel (see docs/marketing.md). Metric refresh jobs queued on
// submission run on the `marketing` queue, served by a supervisor-managed
// worker on the VPS.
Schedule::command('marketing:sync-payment-events')->everyMinute()->withoutOverlapping();
Schedule::command('marketing:detect-lifecycle-events')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('marketing:refresh-metrics')->hourly()->withoutOverlapping(55);
Schedule::command('marketing:run-automations')->hourlyAt(5)->withoutOverlapping();
Schedule::command('marketing:dispatch')->everyMinute()->withoutOverlapping(10);
