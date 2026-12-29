<?php

namespace App\Services;

use App\Jobs\RunSync;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The desktop app's web server answers one request at a time: while it talks to the sync server, every click
 * waits. So there a sync runs in the queue worker that NativePHP starts with the app, and the page asks
 * for the result. On the website (no worker) it runs in the request, as before.
 */
class BackgroundSync
{
    private const CURRENT = 'sync-background';

    /** A run nobody picked up for this many seconds: the worker is not there, so do it in the request. */
    private const WORKER_GONE = 90;

    public static function available(): bool
    {
        return (bool) (config('sync.background') ?? config('nativephp-internal.running'));
    }

    /** The result itself, or ['status' => 'started', 'run' => id] to ask for later. */
    public static function start(SyncService $sync): array
    {
        if (! self::available()) {
            return $sync->run();
        }

        $waiting = Cache::get(self::CURRENT);

        // Already in line: it will take the newest changes along. (One that has begun may have passed them.)
        if ($waiting && ! $waiting['started']) {
            if (now()->timestamp - $waiting['at'] < self::WORKER_GONE || self::syncing()) {
                return ['status' => 'started', 'run' => $waiting['run']];
            }

            Cache::forget(self::CURRENT);

            return $sync->run();
        }

        $run = (string) Str::uuid();
        Cache::put(self::CURRENT, ['run' => $run, 'at' => now()->timestamp, 'started' => false], 3600);
        RunSync::dispatch($run);

        return ['status' => 'started', 'run' => $run];
    }

    public static function started(string $run): void
    {
        $current = Cache::get(self::CURRENT);

        if ($current && $current['run'] === $run) {
            Cache::put(self::CURRENT, ['started' => true] + $current, 3600);
        }
    }

    public static function finished(string $run, array $result): void
    {
        Cache::put('sync-result:' . $run, $result, 600);

        $current = Cache::get(self::CURRENT);

        if ($current && $current['run'] === $run) {
            Cache::forget(self::CURRENT);
        }
    }

    /** What came out of a run; null while it is still going. */
    public static function result(string $run): ?array
    {
        return Cache::get('sync-result:' . $run);
    }

    private static function syncing(): bool
    {
        $lock = Cache::lock(SyncService::LOCK, 5);

        if ($lock->get()) {
            $lock->release();

            return false;
        }

        return true;
    }
}
