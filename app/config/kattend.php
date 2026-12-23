<?php

// Kurage 勤怠管理（kattend）の設定（2026-12-23）
return [
    // 管理者にする人のメールアドレス（カンマ区切り）。役割に関係なく管理者として扱う（最初の1人を作るため）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KATTEND_ADMIN_EMAILS', ''))))),

    // 1日の区切り。この時刻から翌日のこの時刻までの打刻を、その日の勤務として数える（夜勤で日をまたいでも1日にまとまる）
    'day_start' => (string) env('KATTEND_DAY_START', '05:00'),

    // 知らせ: 1日の残業（所定外か1日8時間超）がこの分を超えたら「長い残業」
    'long_overtime_minutes' => (int) env('KATTEND_LONG_OVERTIME_MINUTES', 120),
    // 知らせ: 月の「1日8時間を超えた時間」の合計がこの分を超えたら知らせる（既定 36時間＝2160分。36協定で決めた時間に合わせて直す）
    'monthly_over8_warn_minutes' => (int) env('KATTEND_MONTHLY_OVER8_WARN_MINUTES', 2160),

    // ログイン: 社員番号とパスワード（password）／Google Workspace（google）／Microsoft 365（microsoft）
    'auth' => (string) env('KATTEND_AUTH', 'password'),
    'oidc' => [
        'client_id' => (string) env('KATTEND_OIDC_CLIENT_ID', ''),
        'client_secret' => (string) env('KATTEND_OIDC_CLIENT_SECRET', ''),
        // Google Workspace: 自社のドメイン（例 example.co.jp）。これと違うドメインのアカウントは入れない
        'google_hd' => (string) env('KATTEND_GOOGLE_HD', ''),
        // Microsoft 365: 自社のテナントID（GUID）。無ければ入れない
        'ms_tenant' => (string) env('KATTEND_MS_TENANT', ''),
    ],
    // ログインの失敗が続いたら止める（同じIDで5回・同じ接続元で20回、15分のうちに間違えたら15分）
    'login_max_per_id' => (int) env('KATTEND_LOGIN_MAX_PER_ID', 5),
    'login_max_per_ip' => (int) env('KATTEND_LOGIN_MAX_PER_IP', 20),
    'login_window' => (int) env('KATTEND_LOGIN_WINDOW', 900),

    // AI の入口（POST /mcp）の合言葉。空なら HTTP の入口は使えない（SSH の入口 php artisan kattend:mcp-call は使える）
    'mcp_token' => (string) env('KATTEND_MCP_TOKEN', ''),

    // 公開デモのときだけ true
    'demo' => (bool) env('KATTEND_DEMO', false),
    'demo_password' => (string) env('KATTEND_DEMO_PASSWORD', ''),
    // デモのログイン（ログインID）
    'demo_users' => [
        'staff' => 'D1003',
        'chief' => 'D1001',
        'admin' => 'D9001',
    ],
    'store_url' => (string) env('KATTEND_STORE_URL', 'https://kappstore.exbridge.jp/app.php?id=a2da3aa4a5cc0b39'),
];
