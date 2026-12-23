@php
    $url = 'https://proto.exbridge.jp/kattend/';
    $title = '勤怠管理システムをオンプレミスで｜Kurage 勤怠管理 デモ（打刻・申請承認・有給・月の締め・給与CSV）';
    $desc = 'ブラウザで出勤・退勤・休憩を打刻し、打刻の修正・残業・休暇・休日出勤を申請して部署の責任者が承認し、月ごとに集計して締め、給与ソフト向けのCSVを出す勤怠管理システムです。打刻は丸めずに秒まで残し、直すときも元の打刻を消しません。PHPとSQLiteのサーバーで動き、データは自社のサーバーに置けます。架空の会社のデータで実物を触れるデモです。';
    $share = "【Kurage 勤怠管理】ブラウザで打刻→打刻の修正・残業・休暇を申請→部署の責任者が承認→月ごとに集計して締め→給与ソフト向けCSV。打刻は丸めずに秒まで残し、直しても元の打刻は消しません。PHPのサーバーで動きます。\n".$url;
    $store = config('kattend.store_url', 'https://kappstore.exbridge.jp/');
    $users = config('kattend.demo_users');
@endphp
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kurage 勤怠管理">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $url }}demo-img/og.png">
<meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="https://exbridge.jp/images/logo-mark-128.png">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'Kurage 勤怠管理', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'PHP が動くサーバー', 'description' => $desc, 'url' => $url, 'image' => $url.'demo-img/og.png', 'inLanguage' => 'ja', 'publisher' => ['@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>
<style>
:root{--ink:#1f2937;--sub:#4b5563;--line:#e5e7eb;--acc:#d97706;--teal:#0f766e;--bg:#fafaf9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:-apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.8}
a{color:var(--teal)}
header.top{background:#fff;border-bottom:1px solid var(--line)}
.wrap{max-width:1040px;margin:0 auto;padding:0 16px}
header.top .wrap{display:flex;align-items:center;gap:10px;height:58px}
header.top img{width:32px;height:32px}
header.top a.brand{font-weight:700;color:var(--ink);text-decoration:none;font-size:17px}
header.top .by{margin-left:auto;font-size:12.5px;color:var(--sub)}
.hero{background:#fff;border-bottom:1px solid var(--line)}
.hero .wrap{display:grid;grid-template-columns:1fr 200px;gap:24px;align-items:center;padding:34px 16px 30px}
.hero h1{font-size:clamp(23px,4vw,34px);line-height:1.35;margin:0 0 12px}
.hero p{margin:0;color:var(--sub);font-size:15.5px}
.hero img.mascot{width:100%;max-width:200px;height:auto;object-fit:contain}
.share{display:flex;flex-wrap:wrap;gap:8px;padding:12px 0}
.share a,.share button{font:inherit;font-size:13px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 14px;color:var(--ink);text-decoration:none;cursor:pointer}
.login{background:#fff;border:2px solid var(--acc);border-radius:12px;padding:18px 20px;margin:8px 0 26px;display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center}
.login h2{margin:0 0 4px;font-size:18px}
.login dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:8px 0 0;font-size:14.5px}
.login dt{color:var(--sub)} .login dd{margin:0;font-family:ui-monospace,Menlo,monospace;word-break:break-all}
.btn{display:inline-block;background:var(--acc);color:#fff;font-weight:700;border-radius:8px;padding:12px 22px;text-decoration:none;white-space:nowrap}
section.s{margin:0 0 34px}
section.s h2{font-size:21px;margin:0 0 12px;padding-left:10px;border-left:5px solid var(--acc);line-height:1.4}
.shot{background:#fff;border:1px solid var(--line);border-radius:10px;padding:8px;margin:12px 0}
.shot img{width:100%;height:auto;display:block;border-radius:6px}
.shot figcaption{font-size:13px;color:var(--sub);padding:6px 4px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.card h3{margin:0 0 6px;font-size:16px}
.card p{margin:0;font-size:14.5px;color:var(--sub)}
.flow{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 4px;padding:0;list-style:none}
.flow li{background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px 10px;font-size:13.5px}
.flow li b{font-weight:600;color:var(--teal)}
ol.steps{padding-left:1.3em;margin:0} ol.steps li{margin:0 0 6px}
.note{font-size:13.5px;color:var(--sub)}
footer{border-top:1px solid var(--line);background:#fff;font-size:13px;color:var(--sub);padding:18px 0;margin-top:20px}
@media (max-width:720px){header.top .by{display:none}header.top a.brand{white-space:nowrap}.hero .wrap{grid-template-columns:1fr}.hero img.mascot{max-width:120px}.login{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <img src="https://exbridge.jp/images/logo-mark-128.png" alt="エクスブリッジ" width="32" height="32">
  <a class="brand" href="{{ $url }}">Kurage 勤怠管理</a>
  <span class="by">株式会社エクスブリッジ（名古屋）</span>
</div></header>

<div class="hero"><div class="wrap">
  <div>
    <h1>勤怠管理システムをオンプレミスで。打刻から申請と承認、月の締め、給与ソフトへの CSV まで</h1>
    <p>Kurage 勤怠管理は、社員がブラウザで出勤・退勤・休憩を打刻し、打刻の修正・残業・休暇・休日出勤を申請して、部署の責任者が承認する勤怠管理システムです。日ごと・月ごとに実労働・所定外・深夜・法定休日を数え、管理者が月を締めて、給与ソフト向けの CSV を出します。PHP と SQLite のサーバーで動き、データは自社のサーバーに置けます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png" alt="Kurage のマスコット" width="200" height="200">
</div></div>

<main class="wrap">
  <div class="share">
    <a href="https://x.com/intent/post?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">Xで共有</a>
    <button type="button" data-copy="{{ $share }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='コピーしました'})">紹介文とURLをコピー</button>
  </div>

  <div class="login">
    <div>
      <h2>デモを触る</h2>
      <div class="note">架空の会社「くらげ商事」の社員8人の、2か月ぶんの打刻と申請が入っています。名前はすべて作りものです。中身は1時間ごとに元に戻ります。3つの立場で入れます。</div>
      <dl>
        <dt>担当（社員）</dt><dd>{{ $users['staff'] }}</dd>
        <dt>責任者（承認する人）</dt><dd>{{ $users['chief'] }}</dd>
        <dt>管理者（締め・CSV）</dt><dd>{{ $users['admin'] }}</dd>
        <dt>パスワード</dt><dd>{{ config('kattend.demo_password') }}</dd>
      </dl>
    </div>
    <a class="btn" href="{{ url('/admin') }}">デモを開く</a>
  </div>

  <section class="s">
    <h2>1か月の流れ：打刻 → 申請と承認 → 集計 → 締め → CSV</h2>
    <ul class="flow">
      <li>打刻 <b>社員</b></li><li>打刻の修正・残業・休暇の申請 <b>社員</b></li><li>承認・差し戻し <b>部署の責任者</b></li><li>月の集計と締め <b>管理者</b></li><li>給与ソフト向け CSV <b>管理者</b></li>
    </ul>
    <p class="note">締めた月は、打刻も申請の承認もできなくなります。解除するときは、管理者が理由を書きます。締めも解除も記録に残ります。</p>
    <figure class="shot"><img src="demo-img/dashboard.png" alt="Kurage 勤怠管理のダッシュボード。いまの時刻と、出勤・休憩開始・休憩終了・退勤のボタン、自分の今月の実労働・所定外・有給の残り、承認待ちや打刻漏れの知らせ" width="1400" height="900"><figcaption>ダッシュボード。いまの状態で押せる打刻のボタンだけが色つきで出ます。下に、承認待ち・差し戻し・打刻漏れ・長い残業の知らせが並びます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>できること</h2>
    <div class="grid">
      <div class="card"><h3>ブラウザで打刻する</h3><p>出勤・退勤・休憩開始・休憩終了の4つ。時刻はサーバーの時計で、秒まで残し、丸めません。いまの状態で押せないボタン（出勤の前の退勤など）は押せません。夜勤で日をまたいでも、1日の勤務としてまとまります。</p></div>
      <div class="card"><h3>打刻を直すときも、元の打刻は消さない</h3><p>押し忘れ・押し間違いは「打刻の修正」で申請します。承認されると正しい時刻の打刻が足され、間違えた打刻には取り消しの印が付きます。打刻の行は、だれも書き換えも削除もできません。</p></div>
      <div class="card"><h3>申請と承認</h3><p>打刻の修正・残業・休暇・休日出勤の4種類。部署の責任者に承認待ちが並び、承認するか、理由を書いて差し戻します。自分の申請は、管理者でも自分で承認できません。</p></div>
      <div class="card"><h3>勤務パターンと予定</h3><p>始業・終業・休憩・所定の勤務日・法定休日の曜日を勤務パターンで決め、社員ごとに割り当てます。祝日やシフトの変更は、その日だけ予定として入れます。</p></div>
      <div class="card"><h3>日ごと・月ごとに数える</h3><p>実労働・所定外・1日8時間を超えた時間・深夜（22時〜翌5時）・法定休日の勤務・遅刻・早退・欠勤を、勤務表と月の集計に出します。数え方は画面の下に書いてあります。</p></div>
      <div class="card"><h3>有給休暇の残り</h3><p>付与した日数と期限を入れておくと、承認された休暇の申請から使った日数を引き、残りを出します。半日の休暇も数えます。残りが足りない申請は出せません。</p></div>
      <div class="card"><h3>打刻漏れ・長い残業を知らせる</h3><p>退勤の打刻が無い日、出勤日なのに打刻も休暇も無い日、長い残業の日、月の残業の合計が目安を超えたときに、ダッシュボードに知らせが出ます。目安の時間は会社の決まりに合わせて変えられます。</p></div>
      <div class="card"><h3>月を締めて、給与ソフトへ</h3><p>管理者が月を締め、社員ごとの月の合計（または日ごと）の CSV を出します。承認待ちの申請が残っていると締められません。</p></div>
      <div class="card"><h3>社員マスタとアカウント</h3><p>社員番号とパスワードで入ります。Google Workspace か Microsoft 365 のアカウントで入る設定もでき、そのときは自社の組織のアカウントだけを通します。ログインの失敗が続くと、しばらく止めます。</p></div>
      <div class="card"><h3>AI から読める（MCP）</h3><p>Claude Code などの AI が、勤務表・月の集計・申請・打刻漏れを読み、申請を点検し、本人の申請の下書きを作れます。打刻・承認・締め・CSV の道具はありません。AI が呼んだものは記録に残ります。</p></div>
    </div>
    <figure class="shot"><img src="demo-img/timesheet.png" alt="勤務表の画面。1人の1か月の、日ごとの予定・出勤・退勤・休憩・実労働・所定外・1日8時間超・深夜・法定休日・遅刻・早退と、休暇や打刻漏れの印" width="1400" height="1100"><figcaption>勤務表。打刻漏れや長い残業の日には赤い字で印が出ます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>デモで試せること</h2>
    <ol class="steps">
      <li>「担当」で入り、ダッシュボードの「出勤」を押す。「勤怠の申請」で、退勤を忘れた日の「打刻の修正」を作って申請する</li>
      <li>「責任者」で入り、承認待ちの申請を開いて「承認する」か「差し戻す」を押す。勤務表で、足された打刻を確かめる</li>
      <li>「管理者」で入り、「月の集計・締め」で先月の合計を見て、給与ソフト向けの CSV を出す。月を締める・締めを解除する</li>
    </ol>
    <p class="note">デモでは、社員マスタ・アカウント・勤務パターンは見るだけです。</p>
  </section>

  <section class="s">
    <h2>関連するページ</h2>
    <ul>
      <li><a href="{{ $store }}">Kurage 勤怠管理の販売ページ（Kurage App Store・ソースコード一式）</a></li>
      <li><a href="https://proto.exbridge.jp/kexpense/#ref=kattend-demo">Kurage 経費精算のデモ（申請・承認・経理の確認・仕訳の CSV）</a></li>
      <li><a href="https://proto.exbridge.jp/kvgw/#ref=kattend-demo">Kurage Vibe Groupware のデモ（社員マスタ・メッセージ・掲示板・施設予約・ワークフロー）</a></li>
    </ul>
  </section>
</main>
<footer><div class="wrap">Kurage 勤怠管理 ・ 株式会社エクスブリッジ（名古屋） ・ <a href="https://exbridge.jp/#ref=kattend-demo">exbridge.jp</a></div></footer>
</body>
</html>
