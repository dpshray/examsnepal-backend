<?php

namespace App\Services\Notices;

use App\Models\Notice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Posts a published notice to the Facebook Page as a photo post. The image is
 * rendered by the admin panel (the browser shapes Devanagari correctly, which
 * server-side image libraries here don't) and uploaded with the publish
 * request; it's kept on disk so a failed post can be retried.
 */
class FacebookNoticePoster
{
    private const HASHTAGS = [
        'loksewa' => '#Loksewa #LokSewaAayog',
        'entrance' => '#EntranceExam',
        'license' => '#LicenseExam',
    ];

    public static function configured(): bool
    {
        return false;
    }

    public function noticeUrl(Notice $notice): string
    {
        return config('notices.site_url').'/notices/'.$notice->slug;
    }

    public function defaultCaption(Notice $notice): string
    {
        $lines = [$notice->displayTitle(), ''];
        $lines[] = '🏛 '.$notice->organization;
        if ($notice->published_date_bs) {
            $lines[] = '📅 Published: '.$notice->published_date_bs.' BS';
        }
        if ($notice->application_deadline_ad) {
            $lines[] = '⏰ Apply by: '.$notice->application_deadline_ad->format('j M Y');
        }
        if ($notice->exam_date_bs || $notice->exam_date_ad) {
            $lines[] = '📝 Exam: '.($notice->exam_date_bs ? $notice->exam_date_bs.' BS' : $notice->exam_date_ad->format('j M Y'));
        }
        $lines[] = '';
        $lines[] = 'Full details & official notice 👉 '.$this->noticeUrl($notice);
        $lines[] = '';
        $lines[] = trim('#ExamsNepal '.(self::HASHTAGS[$notice->category] ?? '').' #NepalExams');

        return implode("\n", $lines);
    }

    public function storeImage(Notice $notice, string $contents): void
    {
        Storage::disk('local')->put($this->imagePath($notice), $contents);
    }

    public function hasStoredImage(Notice $notice): bool
    {
        return Storage::disk('local')->exists($this->imagePath($notice));
    }

    /**
     * Disabled: Notices feature has been retired.
     */
    public function post(Notice $notice, string $caption): bool
    {
        return false;
    }

    public static function postUrl(?string $postId): ?string
    {
        return $postId ? 'https://www.facebook.com/'.$postId : null;
    }

    private function imagePath(Notice $notice): string
    {
        return "notices/facebook/{$notice->id}.png";
    }
}
