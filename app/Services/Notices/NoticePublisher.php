<?php

namespace App\Services\Notices;

use App\Models\Notice;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Publishing actions are disabled because the Notices feature has been retired.
 * Cache helpers are retained for compatibility.
 */
class NoticePublisher
{
    /** Disabled: Notices feature has been retired. */
    public function afterEnrichment(Notice $notice): void
    {
    }

    /** Disabled: Notices feature has been retired. */
    public function publishWithoutAi(Notice $notice): void
    {
    }

    public function canAutoPublish(Notice $notice): bool
    {
        return false;
    }

    /** Disabled: Notices feature has been retired. */
    public function publish(Notice $notice): void
    {
    }

    /**
     * Public list/detail responses are cached under a version number; bumping
     * it invalidates them all without needing a taggable cache store.
     */
    public function flushCaches(): void
    {
        Cache::forever('notices:cache-version', (int) Cache::get('notices:cache-version', 1) + 1);
    }

    public static function cacheKey(string $suffix): string
    {
        return 'notices:v'.Cache::get('notices:cache-version', 1).':'.$suffix;
    }

    /**
     * Cache::remember() that never fails the request: if the store cannot be
     * read or written (e.g. a file-cache directory owned by the cron user),
     * report it and serve the freshly computed value instead of a 500.
     */
    public static function remember(string $key, DateTimeInterface|int $ttl, Closure $callback): mixed
    {
        try {
            $value = Cache::get($key);
        } catch (Throwable $e) {
            report($e);
            $value = null;
        }

        if ($value !== null) {
            return $value;
        }

        $value = $callback();

        try {
            Cache::put($key, $value, $ttl);
        } catch (Throwable $e) {
            report($e);
        }

        return $value;
    }
}
