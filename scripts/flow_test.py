#!/usr/bin/env python3
"""打刻 → 打刻の修正の申請 → 承認 → 勤務表 → 月の集計・締め・解除 → CSV を、画面を操作して通す（確認用・2026-12-23）。
見本を入れ直した直後（kattend:demo-seed --fresh）に動かす。使い捨てのブラウザ（Playwright の Chromium）。
  /usr/bin/python3 scripts/flow_test.py <base_url> <デモのパスワード>"""
import datetime, os, sys, re
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'outputs', 'flow'); os.makedirs(OUT, exist_ok=True)
res = []
def ok(name, cond, note=''):
    res.append(bool(cond)); print('ok ' if cond else 'NG ', name, note)
def login(b, lid):
    ctx = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP', accept_downloads=True); pg = ctx.new_page()
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[autocomplete=username]', lid); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
    pg.wait_for_load_state('networkidle')
    return ctx, pg
def act(pg, label, fill=None):
    pg.get_by_role('button', name=label, exact=True).first.click()
    dlg = pg.locator('.fi-modal-window:visible').last; dlg.wait_for(timeout=10000)
    if fill:
        dlg.locator('textarea').first.fill(fill)
    dlg.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first.click()
    pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(1000)
def has(pg, text, timeout=10000):
    # 公開サーバーは画面の書き換えが遅いことがあるので、文字が出るまで待つ
    try:
        pg.get_by_text(text).first.wait_for(timeout=timeout); return True
    except Exception:
        return False
with sync_playwright() as p:
    b = p.chromium.launch()
    # 0) 説明ページ
    ctx = b.new_context(); pg = ctx.new_page(); pg.goto(BASE + '/'); ok('説明ページ', '勤怠管理システムをオンプレミスで' in pg.content()); ctx.close()
    # 0.5) 違うパスワード
    ctx = b.new_context(locale='ja-JP'); pg = ctx.new_page(); pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[autocomplete=username]', 'D1003'); pg.fill('input[type=password]', 'wrong-password'); pg.click('button[type=submit]'); pg.wait_for_timeout(1500)
    ok('違うパスワードは入れない', 'ログインIDまたはパスワードが違います' in pg.content()); ctx.close()
    # 1) 担当: 出勤 → 休憩開始 を押す
    ctx, pg = login(b, 'D1003')
    pg.screenshot(path=os.path.join(OUT, '01_staff_dashboard.png'), full_page=True)
    ok('担当: 打刻のボタン', pg.get_by_role('button', name='出勤').count() == 1)
    pg.get_by_role('button', name='出勤').click(); pg.wait_for_timeout(1500)
    ok('担当: 出勤を記録', '出勤を記録しました' in pg.content() or '勤務中' in pg.content())
    pg.get_by_role('button', name='休憩開始').click(); pg.wait_for_timeout(1500)
    ok('担当: 休憩中になる', '休憩中' in pg.content())
    pg.screenshot(path=os.path.join(OUT, '02_staff_punched.png'), full_page=True)
    # 1.5) 担当: 有給の申請を作って申請する
    pg.goto(BASE + '/admin/requests/create?type=leave'); pg.wait_for_load_state('networkidle')
    # 休日には有給を使えないので、次の平日（見本の勤務パターンは月〜金）で申請する
    day = datetime.date.today() + datetime.timedelta(days=1)
    while day.weekday() >= 5: day += datetime.timedelta(days=1)
    pg.locator('input[type=date]').first.fill(day.isoformat())
    pg.get_by_label('休暇の種類').select_option(label='有給休暇（午後）')
    pg.get_by_label('理由').fill('通しの確認')
    pg.get_by_role('button', name='下書きとして保存する').click(); pg.wait_for_url(re.compile(r'/admin/requests/\d+$'), timeout=20000); pg.wait_for_load_state('networkidle')
    act(pg, '申請する'); ok('担当: 休暇を申請', '申請中' in pg.content())
    leave_url = pg.url
    # 1.6) 担当: 勤務表（打刻漏れの印）
    pg.goto(BASE + '/admin/timesheet'); pg.wait_for_load_state('networkidle')
    ok('担当: 勤務表に打刻漏れ', '退勤の打刻がありません' in pg.content())
    pg.screenshot(path=os.path.join(OUT, '03_staff_timesheet.png'), full_page=True)
    ok('担当: 月の集計は見られない', pg.goto(BASE + '/admin/monthly').status == 403)
    ctx.close()
    # 2) 責任者: 承認待ち（打刻の修正）を承認 → 勤務表で打刻漏れが消える
    ctx, pg = login(b, 'D1001')
    ok('責任者: 知らせに承認待ち', '承認待ち' in pg.content())
    pg.goto(BASE + '/admin/requests'); pg.wait_for_load_state('networkidle')
    pg.locator('table a, table tr').filter(has_text='打刻の修正').first.click(); pg.wait_for_url(re.compile(r'/admin/requests/\d+$')); pg.wait_for_load_state('networkidle')
    act(pg, '承認する'); ok('責任者: 打刻の修正を承認', '承認済み' in pg.content())
    pg.goto(leave_url); pg.wait_for_load_state('networkidle'); act(pg, '差し戻す', '午後の会議と重なっています'); ok('責任者: 休暇を差し戻す', '差し戻し' in pg.content())
    pg.screenshot(path=os.path.join(OUT, '04_chief_request.png'), full_page=True)
    emp = 5  # D1003 の id（見本の5人目）
    pg.goto(BASE + f'/admin/timesheet?employee={emp}'); pg.wait_for_load_state('networkidle')
    ok('責任者: 部下の勤務表', '波多野' in pg.content())
    ok('責任者: 修正で打刻漏れが消えた', pg.content().count('退勤の打刻がありません') == 0, '')
    ok('責任者: 勤務表に修正の印', '修正あり' in pg.content())
    pg.screenshot(path=os.path.join(OUT, '04b_chief_timesheet.png'), full_page=True)
    pg.goto(BASE + '/admin/timesheet?employee=8'); pg.wait_for_load_state('networkidle')
    ok('責任者: 製造部の人は選べない', '入江' not in pg.content())
    ctx.close()
    # 3) 管理者: 月の集計 → CSV → 先月を締める（承認待ちがあれば止まる）→ 解除
    ctx, pg = login(b, 'D9001')
    pg.goto(BASE + '/admin/monthly'); pg.wait_for_load_state('networkidle')
    ok('管理者: 月の集計', '波多野' in pg.content() and '岬' in pg.content())
    pg.get_by_role('button', name='← 前の月').click(); pg.wait_for_timeout(1500)
    pg.screenshot(path=os.path.join(OUT, '05_admin_monthly.png'), full_page=True)
    with pg.expect_download() as dl:
        pg.get_by_role('link', name=re.compile('給与ソフト向け CSV')).click()
    path = os.path.join(OUT, 'month.csv'); dl.value.save_as(path)
    txt = open(path, 'rb').read().decode('cp932')
    ok('管理者: CSV（Shift_JIS）', txt.startswith('社員番号,氏名,部署') and '波多野' in txt, f'{len(txt.splitlines())}行')
    act(pg, 'この月を締める'); ok('管理者: 先月を締める', has(pg, '締め済み'))
    act(pg, '締めを解除する', '通しの確認で解除'); ok('管理者: 締めを解除', has(pg, '締めていません'))
    pg.goto(BASE + '/admin/audit-logs'); pg.wait_for_load_state('networkidle')
    ok('管理者: 記録に締めと解除', '締めを解除した' in pg.content() and 'CSV' in pg.content())
    pg.goto(BASE + '/admin/employees'); pg.wait_for_load_state('networkidle'); ok('管理者: 社員マスタ', '入江' in pg.content())
    pg.screenshot(path=os.path.join(OUT, '06_admin_employees.png'), full_page=True)
    ctx.close()
    b.close()
print(f'{sum(res)}/{len(res)} ok')
sys.exit(0 if all(res) else 1)
