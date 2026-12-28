<?php

namespace App\Console\Commands;

use App\Models\Notice;
use App\Services\Notices\Enrichment\NoticeAiClient;
use App\Services\Notices\Enrichment\NoticeEnricher;
use App\Services\Notices\Enrichment\NoticeTextExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs the same notices through several models and records what each
 * extracted - nothing is saved to the notices table. Used to pick the
 * cheapest model that is still accurate on real (often scanned, Nepali)
 * notices. Results: storage/app/notices/ai-compare-*.json
 */
class CompareNoticeAiModels extends Command
{
    protected $signature = 'notices:ai-compare
        {--models= : Comma-separated model ids (default: configured model + fallback)}
        {--limit=20 : Number of notices}
        {--ids= : Comma-separated notice ids instead of an automatic sample}';

    protected $description = 'Disabled: Notices feature has been retired';

    public function handle(NoticeTextExtractor $extractor, NoticeEnricher $enricher): int
    {
        $this->error('Notices feature is retired - notices:ai-compare is disabled.');

        return self::FAILURE;
    }

    /** A spread across sources, favouring notices with attachments (the hard cases). */
    private function sample()
    {
        if ($ids = $this->option('ids')) {
            return Notice::with('source')->whereIn('id', explode(',', $ids))->get()->values();
        }

        $limit = (int) $this->option('limit');

        return Notice::with('source')
            ->where('status', 'pending')
            ->get()
            ->groupBy('source_id')
            ->map(fn ($group) => $group->sortByDesc(fn ($n) => count($n->attachment_urls ?? []))->values())
            ->pipe(function ($groups) use ($limit) {
                // Round-robin across sources.
                $picked = collect();
                for ($round = 0; $picked->count() < $limit && $round < 10; $round++) {
                    foreach ($groups as $group) {
                        if ($picked->count() < $limit && isset($group[$round])) {
                            $picked->push($group[$round]);
                        }
                    }
                }

                return $picked;
            })
            ->values();
    }
}
