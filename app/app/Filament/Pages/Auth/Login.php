<?php

namespace App\Filament\Pages\Auth;

use App\Models\AuditLog;
use App\Support\LoginGuard;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * ログイン（社員番号＋パスワード。kvgw と同じ）。
 * 失敗が続いたら止める（LoginGuard）。Google Workspace／Microsoft 365 にしたときは、ボタン（/auth/oidc）から入る。
 */
class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        $id = (string) ($this->data['login_id'] ?? '');
        $ip = request()->ip();
        if (LoginGuard::blocked($id, $ip)) {
            throw ValidationException::withMessages(['data.login_id' => 'ログインの失敗が続いたため、しばらくログインできません。15分ほどしてからお試しください。']);
        }
        try {
            $res = parent::authenticate();
        } catch (ValidationException $e) {
            if (isset($e->errors()['data.login_id'])) {
                LoginGuard::fail($id, $ip);
            }
            throw $e;
        }
        if ($res && ($u = Filament::auth()->user())) {
            LoginGuard::clear($id, $ip);
            $u->forceFill(['last_login_at' => now()])->saveQuietly();
            AuditLog::note('login', 'ログインした（社員番号とパスワード）', $u, 'user:'.$u->id);
        }
        return $res;
    }

    public function form(Schema $schema): Schema
    {
        if (config('kattend.auth', 'password') !== 'password') {
            return $schema->components([]);
        }
        return $schema->components([$this->getLoginIdFormComponent(), $this->getPasswordFormComponent(), $this->getRememberFormComponent()]);
    }

    protected function getLoginIdFormComponent(): Component
    {
        return TextInput::make('login_id')->label('ログインID（社員番号）')->required()->autocomplete('username')->autofocus();
    }

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return ['login_id' => trim((string) ($data['login_id'] ?? '')), 'password' => (string) ($data['password'] ?? '')];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages(['data.login_id' => 'ログインIDまたはパスワードが違います。']);
    }

    protected function getFormActions(): array
    {
        return config('kattend.auth', 'password') === 'password' ? parent::getFormActions() : [];
    }
}
