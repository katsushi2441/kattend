#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-12-23）。
#   outputs/kattend-kit-YYYYMMDD.zip  … app/（vendor は本番用だけ・画面の css と js 入り）・INSTALL.md・LICENSE
# .env・データベース・ログ・テストは入れない。composer は Docker の composer:2 で動かす（PHP 8.3 に固定した platform のまま）。
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAMP=$(date +%Y%m%d)
WORK=$(mktemp -d)
KIT="$WORK/kattend"
mkdir -p "$KIT" "$ROOT/outputs"
rsync -a --exclude '.env' --exclude 'vendor' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  --exclude 'storage/app/private/*' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' \
  --exclude 'bootstrap/cache/*.php' --exclude 'CLAUDE.md' --exclude 'AGENTS.md' --exclude '.phpunit*' --exclude 'phpunit.xml' \
  "$ROOT/app/" "$KIT/app/"
docker run --rm -u "$(id -u)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$KIT/app:/app" -w /app composer:2 \
  composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --no-scripts
docker run --rm -u "$(id -u)" -e HOME=/tmp -v "$KIT/app:/app" -w /app composer:2 php artisan package:discover --ansi >/dev/null
rm -f "$KIT/app/bootstrap/cache/"*.php
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"; mkdir -p "$KIT/mcp"
# AI の入口の SSH の中継は当社の置き場所を外して入れる（接続先は同じフォルダの kattend_mcp.env から読む）
sed -e "s#'/home/kojima/work/aixec/.env'#__DIR__ . '/kattend_mcp.env'#" -e "s#'/home/users/1/exbridge/bin/php'#'php'#" -e "s#aixec/.env#kattend_mcp.env#g" -e "s#/home/kojima/work/kattend/mcp/#/path/to/kattend/mcp/#g" \
  "$ROOT/mcp/kattend_mcp_ssh.php" > "$KIT/mcp/kattend_mcp_ssh.php"
printf '# kattend_mcp_ssh.php が読む接続先（このファイルは 600 にする）\nHETEML_SSH_HOST=server.example.co.jp\nHETEML_SSH_PORT=22\nHETEML_SSH_USER=user\nHETEML_SSH_PASS=\n' > "$KIT/mcp/kattend_mcp.env.example"
if grep -n -E 'kojima|exbridge/bin' "$KIT/mcp/kattend_mcp_ssh.php"; then echo '社内のパスが残っている' >&2; exit 1; fi
OUT="$ROOT/outputs/kattend-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kattend)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
