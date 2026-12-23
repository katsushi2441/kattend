<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 最初の管理者を作る（2026-12-23）。置いた直後はだれもいないので、これで1人作ってから画面で社員とアカウントを足す。
 *   php artisan kattend:make-admin admin "山田 太郎" [admin@example.co.jp]
 * パスワードはその場で作って1回だけ表示する。同じログインIDの人がいれば、管理者にしてパスワードを作り直す。
 */
class MakeAdmin extends Command
{
    protected $signature = 'kattend:make-admin {login_id} {name=管理者} {email?}';

    protected $description = '管理者を1人作る（パスワードは1回だけ表示）';

    public function handle(): int
    {
        $id = trim((string) $this->argument('login_id'));
        if (! preg_match('/^[A-Za-z0-9\-_.@]{1,40}$/', $id)) {
            $this->error('ログインIDは英数字（- _ . @ も可）40文字までです。');
            return self::FAILURE;
        }
        $email = $this->argument('email') ? strtolower(trim((string) $this->argument('email'))) : null;
        if ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('メールアドレスの形になっていません。');
            return self::FAILURE;
        }
        $pw = Str::password(16, symbols: false);
        $u = User::firstOrNew(['login_id' => $id]);
        $u->fill(['name' => $u->exists ? $u->name : (string) $this->argument('name'), 'role' => 'admin', 'active' => true]);
        if ($email) {
            $u->email = $email;
        }
        $u->password = Hash::make($pw);
        $u->must_change_password = true;
        $u->save();
        $this->info("管理者: {$id}");
        $this->line("パスワード: {$pw}");
        $this->line('入ったら、右上の名前からパスワードを変えてください。');
        return self::SUCCESS;
    }
}
