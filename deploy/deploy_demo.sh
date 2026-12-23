#!/usr/bin/env bash
# Kurage 勤怠管理 の公開デモを proto.exbridge.jp/kattend/ に置く（2026-12-23）。
#   本体: ~/kattend_demo_app（公開フォルダの外。本番の ~/kattend_app とは別）
#   入口: ~/web/proto_exbridge_jp/kattend/（public/ の中身＋ demo/img → demo-img/）
# データは架空の会社「くらげ商事」。毎時 kdeck のゴール kattend-demo-reset が `kattend:demo-seed --fresh` で元に戻す。
# デモのログインは役割ごとに3つ（config/kattend.php の demo_users）。パスワード（公開する）は aixec/.env の KATTEND_DEMO_PASSWORD。
# storage/app は送らない。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . /home/kojima/work/aixec/.env; set +a
: "${KATTEND_DEMO_PASSWORD:?aixec/.env に KATTEND_DEMO_PASSWORD が無い}"
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
PHP=/home/users/1/exbridge/bin/php
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/app/*' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:kattend_demo_app/"
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/../../../kattend_demo_app/#g" "$TMP/index.php"
# デモの説明ページ（/kattend/）は検索に載せる。管理画面（/kattend/admin…）だけ noindex
python3 - "$TMP/.htaccess" <<'PY'
import sys
p = sys.argv[1]; s = open(p).read()
s = s.replace('  Header always set X-Robots-Tag "noindex, nofollow"\n',
              '  <If "%{THE_REQUEST} =~ m#^[A-Z]+ /kattend/(admin|livewire)#">\n    Header always set X-Robots-Tag "noindex, nofollow"\n  </If>\n')
assert '/kattend/(admin|livewire)#' in s
open(p, 'w').write(s)
PY
mkdir -p "$TMP/demo-img"; cp -a ../demo/img/. "$TMP/demo-img/" 2>/dev/null || true
rsync -az -e "$SSH" "$TMP/" "$DEST:web/proto_exbridge_jp/kattend/"
rm -rf "$TMP"
$SSH "$DEST" bash -s <<REMOTE
set -e
cd ~/kattend_demo_app
mkdir -p storage/app/private storage/logs storage/framework/sessions storage/framework/cache/data storage/framework/views bootstrap/cache
if [ ! -f .env ]; then
  cat > .env <<ENV
APP_NAME="Kurage 勤怠管理"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://proto.exbridge.jp/kattend
APP_TIMEZONE=Asia/Tokyo
APP_LOCALE=ja
APP_FALLBACK_LOCALE=ja
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=sqlite
SESSION_DRIVER=file
SESSION_PATH=/kattend
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
KATTEND_DEMO=true
KATTEND_ADMIN_EMAILS=
ENV
  $PHP artisan key:generate --force >/dev/null
fi
# 鍵が空のまま残っていたら作る（初回が途中で止まったときのため）
grep -q '^APP_KEY=base64:' .env || { $PHP artisan config:clear >/dev/null; $PHP artisan key:generate --force >/dev/null; }
# デモのパスワードと販売ページの URL は毎回 aixec/.env の値に合わせる（販売ページが無いうちは Kurage App Store の入口）
grep -v -E '^(KATTEND_DEMO_PASSWORD|KATTEND_STORE_URL)=' .env > .env.tmp
printf 'KATTEND_DEMO_PASSWORD=%s\nKATTEND_STORE_URL="%s"\n' '${KATTEND_DEMO_PASSWORD}' '${KATTEND_STORE_URL:-https://kappstore.exbridge.jp/#ref=kattend-demo}' >> .env.tmp
mv .env.tmp .env; chmod 600 .env
touch database/database.sqlite
$PHP artisan migrate --force >/dev/null
$PHP artisan kattend:demo-seed --fresh
$PHP artisan optimize >/dev/null
REMOTE
code=$(curl -s -o /dev/null -w '%{http_code}' https://proto.exbridge.jp/kattend/)
echo "published: https://proto.exbridge.jp/kattend/ (HTTP $code)"
