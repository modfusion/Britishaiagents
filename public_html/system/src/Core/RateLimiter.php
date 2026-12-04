<?php
declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    /** Returns true if the action is allowed, and records the hit. */
    public static function hit(string $bucket, int $max, int $windowSeconds): bool
    {
        try {
            $since = date('Y-m-d H:i:s', time() - $windowSeconds);
            $count = (int) DB::value('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND created_at > ?', [$bucket, $since]);
            if ($count >= $max) {
                return false;
            }
            DB::insert('rate_limits', ['bucket' => $bucket, 'created_at' => now()]);
            if (random_int(1, 50) === 1) {
                DB::run('DELETE FROM rate_limits WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('Rate limiter: ' . $e->getMessage());
            return true;
        }
    }

    public static function clear(string $bucket): void
    {
        try {
            DB::run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
        } catch (\Throwable) {
        }
    }
}
