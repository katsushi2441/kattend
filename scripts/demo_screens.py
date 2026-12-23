#!/usr/bin/env python3
"""デモの説明ページに載せる画面を撮る（2026-12-23）。見本を入れ直した直後に動かす。
  /usr/bin/python3 scripts/demo_screens.py <base_url> <デモのパスワード>  → demo/img/dashboard.png・timesheet.png・monthly.png・og.png"""
import io, os, sys, urllib.request
from PIL import Image, ImageDraw, ImageFont
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'demo', 'img'); os.makedirs(OUT, exist_ok=True)
def login(b, lid, h=900):
    pg = b.new_page(viewport={'width': 1400, 'height': h}, locale='ja-JP')
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[autocomplete=username]', lid); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin'); pg.wait_for_load_state('networkidle')
    return pg
with sync_playwright() as p:
    b = p.chromium.launch()
    pg = login(b, 'D1001'); pg.screenshot(path=os.path.join(OUT, 'dashboard.png')); pg.close()
    pg = login(b, 'D1001', 1100); pg.goto(BASE + '/admin/timesheet?employee=4'); pg.wait_for_load_state('networkidle')
    pg.evaluate("document.querySelector('input[type=month]') && 0"); pg.screenshot(path=os.path.join(OUT, 'timesheet.png')); pg.close()
    pg = login(b, 'D9001'); pg.goto(BASE + '/admin/monthly'); pg.wait_for_load_state('networkidle'); pg.screenshot(path=os.path.join(OUT, 'monthly.png')); pg.close()
    b.close()
# OGP: 探される言葉（勤怠管理システム）を一番大きく。マスコットは縦横比を変えずに置く
W, H = 1200, 630
F = lambda s, bold=True: ImageFont.truetype('/usr/share/fonts/opentype/noto/NotoSansCJK-%s.ttc' % ('Bold' if bold else 'Regular'), s)
im = Image.new('RGB', (W, H), (255, 255, 255)); d = ImageDraw.Draw(im)
d.rectangle([0, 0, W, 14], fill=(10, 154, 143))
d.text((70, 70), 'Kurage 勤怠管理', font=F(40), fill=(15, 118, 110))
d.text((66, 150), '勤怠管理システム', font=F(112), fill=(17, 24, 39))
d.text((70, 300), 'をオンプレミスで', font=F(64), fill=(17, 24, 39))
d.text((70, 420), 'ブラウザで打刻 → 申請と承認 → 月の締め', font=F(36, False), fill=(55, 65, 81))
d.text((70, 475), '有給の残り・深夜と法定休日の集計・給与CSV', font=F(36, False), fill=(55, 65, 81))
d.text((70, 560), '株式会社エクスブリッジ', font=F(26, False), fill=(75, 85, 99))
m = Image.open(io.BytesIO(urllib.request.urlopen(urllib.request.Request('https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png', headers={'User-Agent': 'Mozilla/5.0'}), timeout=30).read())).convert('RGBA')
m.thumbnail((230, 230)); im.paste(m, (W - m.width - 50, H - m.height - 40), m)
im.save(os.path.join(OUT, 'og.png'))
print('ok', sorted(os.listdir(OUT)))
