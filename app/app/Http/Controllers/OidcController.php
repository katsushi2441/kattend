<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Workspace／Microsoft 365 で入る（OpenID Connect）。kvgw（kvgwc_auth.php）の検証を写した。
 *  - Google: ID Token の hd（Workspace のドメイン）が設定の KATTEND_GOOGLE_HD と同じ人だけ。個人の gmail.com は入れない
 *  - Microsoft: tid が設定の KATTEND_MS_TENANT（自社のテナントID）と同じ人だけ。テナントIDが無ければだれも入れない
 * 署名は RS256 だけ通し、発行者（iss）・発行先（aud）・期限・nonce を確かめる。
 * 入れるのは、メールが一致する「使う」アカウントがある人だけ（アカウントは自動で作らない）。
 */
class OidcController extends Controller
{
    private function conf(): ?array
    {
        $p = config('kattend.auth');
        if ($p === 'google') {
            return ['authorize' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token',
                'jwks' => 'https://www.googleapis.com/oauth2/v3/certs', 'issuers' => ['https://accounts.google.com', 'accounts.google.com']];
        }
        if ($p === 'microsoft') {
            $t = strtolower(trim((string) config('kattend.oidc.ms_tenant')));
            return ['authorize' => "https://login.microsoftonline.com/$t/oauth2/v2.0/authorize", 'token' => "https://login.microsoftonline.com/$t/oauth2/v2.0/token",
                'jwks' => "https://login.microsoftonline.com/$t/discovery/v2.0/keys", 'issuers' => ["https://login.microsoftonline.com/$t/v2.0"]];
        }
        return null;
    }

    private function fail(string $msg)
    {
        return redirect(Filament::getLoginUrl())->with('kattend_oidc_error', $msg);
    }

    public function redirect(Request $request)
    {
        $c = $this->conf();
        abort_unless($c, 404);
        $state = Str::random(32);
        $nonce = Str::random(32);
        $request->session()->put(['kattend_oidc_state' => $state, 'kattend_oidc_nonce' => $nonce]);
        $q = ['client_id' => config('kattend.oidc.client_id'), 'redirect_uri' => route('oidc.callback'), 'response_type' => 'code',
            'scope' => 'openid email profile', 'state' => $state, 'nonce' => $nonce, 'prompt' => 'select_account'];
        if (config('kattend.auth') === 'google' && config('kattend.oidc.google_hd') !== '') {
            $q['hd'] = config('kattend.oidc.google_hd');
        }
        return redirect()->away($c['authorize'].'?'.http_build_query($q));
    }

    public function callback(Request $request)
    {
        $c = $this->conf();
        abort_unless($c, 404);
        $want = (string) $request->session()->pull('kattend_oidc_state', '');
        $nonce = (string) $request->session()->pull('kattend_oidc_nonce', '');
        if ($want === '' || ! hash_equals($want, (string) $request->query('state'))) {
            return $this->fail('ログインの状態を確かめられません。もう一度お試しください。');
        }
        $res = Http::asForm()->timeout(15)->post($c['token'], ['grant_type' => 'authorization_code', 'code' => (string) $request->query('code'),
            'redirect_uri' => route('oidc.callback'), 'client_id' => config('kattend.oidc.client_id'), 'client_secret' => config('kattend.oidc.client_secret')]);
        [$ok, $claims] = self::verify((string) ($res->json('id_token') ?? ''), $nonce, $c);
        if (! $ok) {
            return $this->fail($claims);
        }
        $user = User::whereRaw('lower(email) = ?', [strtolower($claims['email'])])->first();
        if (! $user || ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            return $this->fail('このアカウントでは入れません。管理者にご確認ください。');
        }
        Filament::auth()->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::note('login', 'ログインした（'.(config('kattend.auth') === 'google' ? 'Google Workspace' : 'Microsoft 365').'）', $user, 'user:'.$user->id);
        return redirect()->intended(Filament::getUrl());
    }

    /** ID Token を確かめる。成功なら [true, claims]、だめなら [false, 理由] */
    public static function verify(string $jwt, string $nonce, array $c, ?array $jwks = null): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return [false, 'トークンの形が正しくありません。'];
        }
        $b64 = fn ($s) => base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4));
        $header = json_decode($b64($parts[0]), true);
        $claims = json_decode($b64($parts[1]), true);
        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? '') !== 'RS256') {
            return [false, '署名の方式が正しくありません。'];
        }
        $verified = false;
        foreach ($jwks !== null ? [false] : [false, true] as $force) {   // 鍵が入れ替わった直後は取り直す
            foreach ($jwks ?? self::jwks($c['jwks'], $force) as $k) {
                if (isset($header['kid'], $k['kid']) && $k['kid'] !== $header['kid']) {
                    continue;
                }
                $pem = self::jwkToPem((string) ($k['n'] ?? ''), (string) ($k['e'] ?? ''), $b64);
                if ($pem && openssl_verify($parts[0].'.'.$parts[1], $b64($parts[2]), $pem, OPENSSL_ALGO_SHA256) === 1) {
                    $verified = true;
                    break 2;
                }
            }
        }
        if (! $verified) {
            return [false, '署名を確かめられません。'];
        }
        if (($claims['exp'] ?? 0) < time() - 60) {
            return [false, 'トークンの期限が切れています。'];
        }
        $cid = (string) config('kattend.oidc.client_id');
        if ($cid === '' || ($claims['aud'] ?? '') !== $cid) {
            return [false, '発行先が一致しません。'];
        }
        if (config('kattend.auth') === 'microsoft') {
            $t = strtolower(trim((string) config('kattend.oidc.ms_tenant')));
            if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $t)) {
                return [false, '設定に Microsoft 365 のテナントID（KATTEND_MS_TENANT）がありません。'];
            }
            if (strtolower((string) ($claims['tid'] ?? '')) !== $t) {
                return [false, '許可された組織のアカウントではありません。'];
            }
        }
        if (! in_array($claims['iss'] ?? '', $c['issuers'], true)) {
            return [false, '発行者が一致しません。'];
        }
        if ($nonce === '' || ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            return [false, 'nonce が一致しません。'];
        }
        $email = strtolower((string) ($claims['email'] ?? $claims['preferred_username'] ?? ''));
        if ($email === '' || (isset($claims['email_verified']) && $claims['email_verified'] === false)) {
            return [false, '確かめられたメールアドレスを受け取れません。'];
        }
        if (config('kattend.auth') === 'google') {
            $hd = strtolower(trim((string) config('kattend.oidc.google_hd')));
            if ($hd === '') {
                return [false, '設定に Google Workspace のドメイン（KATTEND_GOOGLE_HD）がありません。'];
            }
            if (strtolower((string) ($claims['hd'] ?? '')) !== $hd) {
                return [false, '許可された組織のアカウントではありません。'];
            }
        }
        $claims['email'] = $email;
        return [true, $claims];
    }

    private static function jwks(string $url, bool $force): array
    {
        $key = 'kattend:jwks:'.md5($url);
        if ($force) {
            Cache::forget($key);
        }
        return Cache::remember($key, 3600, fn () => (array) (Http::timeout(15)->get($url)->json('keys') ?? []));
    }

    private static function jwkToPem(string $n, string $e, \Closure $b64): ?string
    {
        if ($n === '' || $e === '') {
            return null;
        }
        $len = function (int $l) {
            if ($l < 0x80) {
                return chr($l);
            }
            $s = ltrim(pack('N', $l), "\0");
            return chr(0x80 | strlen($s)).$s;
        };
        $int = function (string $x) use ($len) {
            if (ord($x[0]) > 0x7f) {
                $x = "\0".$x;
            }
            return "\x02".$len(strlen($x)).$x;
        };
        $rsa = $int($b64($n)).$int($b64($e));
        $rsa = "\x30".$len(strlen($rsa)).$rsa;
        $bit = "\x03".$len(strlen($rsa) + 1)."\0".$rsa;
        $alg = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $spki = "\x30".$len(strlen($alg.$bit)).$alg.$bit;
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }
}
