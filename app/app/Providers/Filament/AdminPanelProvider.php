<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Pages\Auth\Login;
use App\Filament\Widgets\PunchClock;
use App\Filament\Widgets\MyMonth;
use App\Filament\Widgets\Notices;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // 自分の名前・パスワードを変える画面。公開デモでは出さない（見本のログインを変えられると次の人が入れない）
        if (! config('kattend.demo')) {
            $panel->profile();
        }
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            // 製品の見た目（kbibase と同じ: 左上に Kurage のキャラと製品名・ティールの色・ライトテーマ固定）
            ->brandName('Kurage 勤怠管理')
            ->brandLogo(fn () => view('filament.brand.logo'))
            ->brandLogoHeight('2.6rem')
            ->favicon(asset('img/brand/favicon.png'))
            ->font('Noto Sans JP')
            ->darkMode(false)
            ->colors([
                'primary' => Color::hex('#0a9a8f'),
                'gray' => Color::Slate,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.brand.styles'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => view('filament.brand.login-hero'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_END, fn () => view('filament.brand.footer'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.brand.footer'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                PunchClock::class,
                MyMonth::class,
                Notices::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn () => config('kattend.demo') ? new HtmlString(
                '<div style="background:#fef3c7;color:#78350f;font-size:13px;padding:7px 16px;text-align:center;border-bottom:1px solid #fde68a">'
                .'これは Kurage 勤怠管理 のデモです。データは架空のもので、1時間ごとに元に戻ります。'
                .' <a href="'.e(url('/')).'" style="text-decoration:underline">説明に戻る</a></div>') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => config('kattend.demo') ? view('filament.brand.demo-logins') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.brand.oidc-login'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => auth()->user()?->must_change_password && ! config('kattend.demo') ? new HtmlString('<div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:10px 14px;font-size:14px;margin-bottom:8px">管理者が発行したパスワードのままです。右上の名前から、パスワードを変えてください。</div>') : '');
    }
}
