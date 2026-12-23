# Kurage 勤怠管理の置き方

## 要るもの

- PHP 8.3 以上（拡張: pdo_sqlite・mbstring・intl・fileinfo・openssl）
- Apache（.htaccess と mod_rewrite が使えること）。データベースは SQLite（ファイル1つ）
- SSH で入れること（最初の設定でコマンドを動かす）

## 置く

1. `app/` を、公開フォルダの**外**に置く（例: `~/kattend_app`）。データベースがこの中に入るので、ブラウザから直接見える場所に置かない
2. `app/public/` の中身を、公開フォルダの中の好きな場所に置く（例: `~/web/example.co.jp/kattend/`）
3. 置いた `index.php` の中の `__DIR__.'/../` を、1 の場所を指すように直す（例: `__DIR__.'/../../../kattend_app/'`。3か所）
4. 部品を入れる（zip の配布物には入っている）: `composer install --no-dev --optimize-autoloader`、`php artisan filament:assets`

## 設定する

```sh
cd ~/kattend_app
cp .env.example .env          # APP_URL を公開する URL に、SESSION_PATH をその道筋（例 /kattend）に直す
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan kattend:make-admin A0001 "山田 太郎" admin@example.co.jp
php artisan optimize
```

`.env` は 600 にする（`chmod 600 .env`）。

## 使い始める

1. 表示されたパスワードで `<公開する URL>/admin` に社員番号（例 A0001）で入り、パスワードを変える
2. 「勤務パターン」で始業・終業・休憩・出勤する曜日・法定休日の曜日を決める。夜勤のように勤務が朝5時をまたぐパターンは、「1日の区切り」を勤務の外の時刻（21:00〜翌06:00 なら 12:00 など）にする
3. 「部署」を作り、「社員マスタ」に社員を足して、部署・役職・勤務パターンを決める。部署に責任者を決めると、その人に承認待ちが並ぶ
4. 「アカウント」で社員ごとに社員番号・立場（担当・責任者・管理者）を決め、パスワードを発行する（1回だけ表示されるので本人に渡す）
5. 「有給休暇」で、付与した日・日数・期限を入れる（日数の計算は就業規則に合わせて人が行う）
6. 月の終わりに「月の集計・締め」で気になる点を確かめ、承認待ちが無くなったら締めて、CSV を給与計算に渡す

`.env` で変えられること: 1日の区切り（`KATTEND_DAY_START`）・長い残業の知らせ（`KATTEND_LONG_OVERTIME_MINUTES`）・月の8時間超の知らせ（`KATTEND_MONTHLY_OVER8_WARN_MINUTES`・36協定で決めた時間に合わせる）・ログインの失敗の上限。

## Google Workspace／Microsoft 365 で入る（任意）

`.env` の `KATTEND_AUTH` を `google` か `microsoft` にし、`KATTEND_OIDC_CLIENT_ID`・`KATTEND_OIDC_CLIENT_SECRET` と、Google なら `KATTEND_GOOGLE_HD`（自社のドメイン）、Microsoft なら `KATTEND_MS_TENANT`（自社のテナントID）を書く。リダイレクト URI は `<公開する URL>/auth/oidc/callback`。自社のドメイン（テナント）でないアカウントは通さない。アカウントの「メールアドレス」と同じアドレスの人だけが入れる。

## AI からつなぐ（任意）

MCP に対応した AI（Claude Code など）から、勤怠を読み・申請を点検し・メモを残し・本人の申請の下書きを作れます。承認・差し戻し・締め・打刻・打刻の修正の道具はありません（人が画面で行います）。

- **SSH でつなぐ（勧める）**: AI を動かすパソコンから、このサーバーに SSH で入って `php artisan kattend:mcp-call` を動かします。Claude Code なら、SSH で入れるようにしたうえで
  ```sh
  claude mcp add kattend -s user -- ssh -p <ポート> <ユーザー>@<サーバー> "cd ~/kattend_app && php artisan kattend:mcp-call"
  ```
  パスワードで入るサーバーなら、配布物の `mcp/kattend_mcp_ssh.php`（接続先とパスワードを同じフォルダの kattend_mcp.env から読む中継）も使えます。
- **HTTP でつなぐ**: `.env` の `KATTEND_MCP_TOKEN` に長い合言葉を書き、`POST <公開する URL>/mcp` に `Authorization: Bearer <合言葉>` で JSON-RPC を送ります。空にしておけば HTTP の入口は閉じたままです。

AI が呼んだ道具は、断られたものも含めて「AIの操作記録」（管理者だけが見られる）に残ります。

## 控えを取る

`database/database.sqlite` を毎日ほかの場所に写す。

## 新しい版に替える

`app/` を上書きする（`.env`・`database/*.sqlite`・`storage/app` は残す）→ `php artisan migrate --force` → `php artisan optimize`。
