<?php
declare(strict_types=1);
namespace EpaperSaas\Core {
    // Contract fixture: exercise success, bad return, outage and disabled modes.
    final class RedisStore {
        public static mixed $instance = null;
        public static function client(): mixed { return self::$instance; }
        public static function key(string $key): string { return 'test:'.$key; }
    }
    final class Auth {
        public static int $starts = 0;
        public static function start(): void { self::$starts++; }
    }
}
namespace {
    use EpaperSaas\Core\{RateLimiter, RedisStore, Auth};
    require dirname(__DIR__).'/app/Core/RateLimiter.php';
    function check(bool $ok, string $message): void {
        if (!$ok) throw new RuntimeException($message);
    }
    $fake = new class {
        public int $count = 0;
        public bool $fail = false;
        public bool $bad = false;
        public function eval(string $lua, array $args, int $keys): mixed {
            check($keys === 1 && $args === ['test:rate:login:fixture', 60], 'Redis keys and TTL');
            check(str_contains($lua, "redis.call('INCR'") && str_contains($lua, "redis.call('TTL'") && str_contains($lua, "redis.call('EXPIRE'"), 'Atomic increment and repair');
            if ($this->fail) throw new RuntimeException('fixture outage');
            return $this->bad ? false : ++$this->count;
        }
    };
    RedisStore::$instance = $fake;
    check(RateLimiter::allow('login:fixture', 2, 60), 'first request');
    check(RateLimiter::allow('login:fixture', 2, 60), 'second request');
    check(!RateLimiter::allow('login:fixture', 2, 60), 'third request denied');
    $fake->bad = true;
    check(!RateLimiter::allow('login:fixture', 2, 60), 'bad Redis result denied');
    $fake->fail = true;
    check(!RateLimiter::allow('login:fixture', 2, 60), 'Redis outage denied');
    RedisStore::$instance = null;
    foreach (['login:x','mobile-auth-phone:x','mobile-auth-ip:x','mobile-auth-check:x','desktop-login:x','device-auth-create:x'] as $key) {
        $_SESSION = [];
        check(!RateLimiter::allow($key, 2, 60), 'disabled shared counter denied: '.$key);
    }
    check(Auth::$starts === 0, 'authentication never falls back to session');
    check(!RateLimiter::allow('invalid', 0, 60), 'invalid limit denied');
    $_SESSION = [];
    check(RateLimiter::allow('analytics:fixture', 1, 60), 'non-auth fallback allowed');
    check(!RateLimiter::allow('analytics:fixture', 1, 60), 'non-auth fallback quota');
    $ht = file_get_contents(dirname(__DIR__).'/public_html/.htaccess');
    check(str_contains($ht, 'RewriteCond %{QUERY_STRING}') && str_contains($ht, 'epdi_static_asset:1'), 'version-aware cache rule');
    check(str_contains($ht, 'max-age=0, must-revalidate'), 'unversioned cache revalidation');
    echo "PASS production hardening contract\n";
}
