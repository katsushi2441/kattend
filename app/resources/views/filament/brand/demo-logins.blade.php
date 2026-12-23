{{-- 公開デモのログイン（役割ごと）。押すと、ログインIDとパスワードが入る --}}
@php $pw = config('kattend.demo_password'); $who = ['staff' => '担当（社員）', 'chief' => '責任者（承認する人）', 'admin' => '管理者（締め・CSV）']; @endphp
<div style="background:#f0fdfa;border:1px solid #99f6e4;border-radius:8px;padding:10px 12px;font-size:13.5px;color:#134e4a;line-height:1.8">
    <b>デモ用のログイン</b>（押すとログインIDとパスワードが入ります）
    @foreach (config('kattend.demo_users') as $role => $id)
        <div><button type="button" onclick="(function(){var e=document.querySelector('input[autocomplete=username]'),p=document.querySelector('input[type=password]');e.value='{{ $id }}';e.dispatchEvent(new Event('input',{bubbles:true}));p.value='{{ $pw }}';p.dispatchEvent(new Event('input',{bubbles:true}));})()"
            style="text-decoration:underline;color:#0f766e;background:none;border:0;padding:0;cursor:pointer;font:inherit">{{ $who[$role] }}</button>：{{ $id }}</div>
    @endforeach
    パスワード：<b>{{ $pw }}</b>
</div>
