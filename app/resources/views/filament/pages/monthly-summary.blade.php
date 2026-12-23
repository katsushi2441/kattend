<x-filament-panels::page>
    @php
        $hm = fn ($v) => \App\Services\Attendance::hm((int) $v);
        $td = 'padding:7px;border-bottom:1px solid #e5e7eb;white-space:nowrap;text-align:right';
    @endphp
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
        <button type="button" wire:click="shift(-1)" style="border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff">← 前の月</button>
        <input type="month" wire:model.live="ym" style="border:1px solid #cbd5e1;border-radius:8px;padding:6px 10px">
        <button type="button" wire:click="shift(1)" style="border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff">次の月 →</button>
        @if ($closed)
            <span style="background:#e2e8f0;border-radius:999px;padding:3px 12px;font-size:13px;font-weight:700">締め済み（{{ $closed->closed_at?->format('Y-m-d H:i') }}）</span>
        @else
            <span style="background:#fef9c3;border-radius:999px;padding:3px 12px;font-size:13px;font-weight:700">締めていません</span>
        @endif
    </div>
    <div style="overflow-x:auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px">
        <table style="width:100%;min-width:980px;border-collapse:collapse;font-size:13.5px">
            <tr style="background:#f8fafc;color:#475569">
                @foreach (['社員', '部署', '所定日数', '出勤', '休日出勤', '有給', '欠勤', '遅刻/早退', '実労働', '所定外', '8h超', '深夜', '法定休日', '要確認'] as $h)
                    <th style="padding:7px;border-bottom:2px solid #e2e8f0;text-align:{{ $loop->first || $loop->index === 1 ? 'left' : 'right' }};white-space:nowrap">{{ $h }}</th>
                @endforeach
            </tr>
            @forelse ($rows as $m)
                @php $s = $m['sum']; $e = $m['employee']; @endphp
                <tr>
                    <td style="{{ $td }};text-align:left"><a href="{{ url('/admin/timesheet?employee='.$e->id.'&ym='.$m['ym']) }}" style="color:#0a9a8f;text-decoration:underline">{{ $e->no }} {{ $e->name }}</a></td>
                    <td style="{{ $td }};text-align:left">{{ $e->department?->name }}</td>
                    <td style="{{ $td }}">{{ $s['scheduled_days'] }}</td>
                    <td style="{{ $td }}">{{ $s['worked_days'] }}</td>
                    <td style="{{ $td }}">{{ $s['holiday_work_days'] }}</td>
                    <td style="{{ $td }}">{{ $s['paid_days'] }}</td>
                    <td style="{{ $td }}">{{ $s['absent_days'] }}</td>
                    <td style="{{ $td }}">{{ $s['late_count'] }}/{{ $s['early_count'] }}</td>
                    <td style="{{ $td }};font-weight:700">{{ $hm($s['work']) }}</td>
                    <td style="{{ $td }}">{{ $hm($s['overtime']) }}</td>
                    <td style="{{ $td }};{{ $m['month_issues'] ? 'color:#9a3412;font-weight:700' : '' }}">{{ $hm($s['over8']) }}</td>
                    <td style="{{ $td }}">{{ $hm($s['night']) }}</td>
                    <td style="{{ $td }}">{{ $hm($s['legal_holiday']) }}</td>
                    <td style="{{ $td }};{{ $s['issues'] ? 'color:#b91c1c;font-weight:700' : '' }}">{{ $s['issues'] }}</td>
                </tr>
            @empty
                <tr><td colspan="14" style="padding:14px;color:#64748b">この月に在籍している社員がいません。</td></tr>
            @endforelse
        </table>
    </div>
    <div style="font-size:12.5px;color:#64748b;line-height:1.7">
        時間は 時:分（丸めない）。月を締める前に、「要確認」が0件か、承認待ちの申請が残っていないかを確かめてください（承認待ちが残っていると締められません）。
        CSV は Shift_JIS で、時間は分です。給与ソフトの取り込みの列に合わせて使ってください。
    </div>
</x-filament-panels::page>
