{{-- Google Workspace／Microsoft 365 で入るボタン（KATTEND_AUTH が google か microsoft のときだけ） --}}
@php $p = config('kattend.auth'); @endphp
@if (session('kattend_oidc_error'))
    <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:8px;padding:8px 12px;font-size:13.5px">{{ session('kattend_oidc_error') }}</div>
@endif
@if (in_array($p, ['google', 'microsoft'], true))
    <a href="{{ route('oidc.redirect') }}" style="display:block;text-align:center;background:#0a9a8f;color:#fff;border-radius:10px;padding:11px;font-weight:700;text-decoration:none">
        {{ $p === 'google' ? 'Google Workspace のアカウントで入る' : 'Microsoft 365 のアカウントで入る' }}
    </a>
@endif
