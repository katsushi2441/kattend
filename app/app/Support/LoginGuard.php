<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * ログインの失敗が続いたら止める（kvgw と同じ決まり）。
 * 同じログインIDで5回、同じ接続元で20回、15分のうちに間違えたら、15分止める。
 * 実在しないIDでも同じに数える（止まり方の違いで実在のIDを探られないように）。
 */
class LoginGuard
{
    private static function keys(string $loginId, ?string $ip): array
    {
        return ['id' => 'kattend:login:id:'.hash('sha256', mb_strtolower(trim($loginId))), 'ip' => 'kattend:login:ip:'.hash('sha256', (string) $ip)];
    }

    public static function blocked(string $loginId, ?string $ip): bool
    {
        $k = self::keys($loginId, $ip);
        return (int) Cache::get($k['id'], 0) >= (int) config('kattend.login_max_per_id', 5)
            || (int) Cache::get($k['ip'], 0) >= (int) config('kattend.login_max_per_ip', 20);
    }

    public static function fail(string $loginId, ?string $ip): void
    {
        $win = (int) config('kattend.login_window', 900);
        foreach (self::keys($loginId, $ip) as $key) {
            Cache::add($key, 0, $win);   // 窓の始まりで期限を決める（失敗のたびに延ばさない）
            Cache::increment($key);
        }
    }

    public static function clear(string $loginId, ?string $ip): void
    {
        Cache::forget(self::keys($loginId, $ip)['id']);
    }
}
