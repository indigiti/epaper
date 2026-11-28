<?php
namespace EpaperSaas\Core;

final class RateLimiter
{
    // Increment and set/repair expiry in one operation. Existing counters without
    // a TTL (e.g. interrupted old INCR/EXPIRE sequences) recover automatically.
    private const COUNTER = <<<'LUA'
local n = redis.call('INCR', KEYS[1])
if redis.call('TTL', KEYS[1]) < 0 then
    redis.call('EXPIRE', KEYS[1], ARGV[1])
end
return n
LUA;

    private static function requiresSharedCounter(string $bucket): bool
    {
        foreach (['login:', 'mobile-auth-', 'desktop-login:', 'device-auth-create:'] as $prefix) {
            if (str_starts_with($bucket, $prefix)) return true;
        }
        return false;
    }

    public static function allow(string $bucket, int $limit, int $seconds): bool
    {
        if ($bucket === '' || $limit < 1 || $seconds < 1) return false;
        try {
            $redis = RedisStore::client();
            if ($redis) {
                $count = $redis->eval(self::COUNTER, [RedisStore::key('rate:'.$bucket), $seconds], 1);
                if (is_int($count) && $count > 0) return $count <= $limit;
            }
        } catch (\Throwable) {
            // Do not leak Redis credentials, host details or bucket identities.
        }

        // A client can discard a cookie and create a new session. Never use
        // per-session fallback for unauthenticated credential/OTP/device abuse.
        // During Redis failure these entry points deny rather than lose protection.
        if (self::requiresSharedCounter($bucket)) return false;

        // Preserve availability for existing non-authentication callers. This
        // fallback is only a per-session throttle, not a distributed abuse limit.
        Auth::start();
        $key = '_rl_'.hash('sha256', $bucket);
        $now = time();
        $value = $_SESSION[$key] ?? ['n'=>0, 'until'=>$now+$seconds];
        if (($value['until'] ?? 0) <= $now) $value = ['n'=>0, 'until'=>$now+$seconds];
        $value['n']++;
        $_SESSION[$key] = $value;
        return $value['n'] <= $limit;
    }
}
