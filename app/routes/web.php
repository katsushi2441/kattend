<?php

use App\Http\Controllers\CsvController;
use App\Http\Controllers\McpController;
use App\Http\Controllers\OidcController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// 入口はログイン後の画面（公開デモのときだけ説明ページ）
Route::get('/', fn () => config('kattend.demo') ? view('demo-landing') : redirect('/admin'));

// Google Workspace／Microsoft 365 で入る（KATTEND_AUTH が google か microsoft のときだけ）
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::get('/auth/oidc', [OidcController::class, 'redirect'])->name('oidc.redirect');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});

// 給与ソフト向けの CSV（ログインしている管理者だけ）
Route::get('/csv/{ym}/{kind}', CsvController::class)->where(['ym' => '\d{4}-\d{2}', 'kind' => 'month|daily'])
    ->middleware(['web', \Filament\Http\Middleware\Authenticate::class])->name('csv');

// AI の入口（MCP・JSON-RPC）。合言葉（KATTEND_MCP_TOKEN）が無ければ使えない
Route::post('/mcp', McpController::class)->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class])->middleware('throttle:120,1');
