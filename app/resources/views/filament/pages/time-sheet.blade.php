<x-filament-panels::page>
    @php
        $hm = fn ($v) => $v ? \App\Services\Attendance::hm($v) : '';
        $kinds = ['work' => '', 'holiday' => '休', 'legal_holiday' => '法休'];
        $td = 'padding:6px 7px;border-bottom:1px solid #e5e7eb;white-space:nowrap;text-align:right';
    @endphp
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
        <select wire:model.live="employee" style="border:1px solid #cbd5e1;border-radius:8px;padding:7px 10px;min-width:220px">
            @foreach ($choices as $c)
                <option value="{{ $c->id }}">{{ $c->no }} {{ $c->name }}@if($c->status !== 'active')（{{ $c->statusLabel() }}）@endif</option>
            @endforeach
        </select>
        <button type="button" wire:click="shift(-1)" style="border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff">← 前の月</button>
        <input type="month" wire:model.live="ym" style="border:1px solid #cbd5e1;border-radius:8px;padding:6px 10px">
        <button type="button" wire:click="shift(1)" style="border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff">次の月 →</button>
        @if ($m && $m['closed'])<span style="background:#e2e8f0;border-radius:999px;padding:3px 12px;font-size:13px;font-weight:700">締め済み</span>@endif
        <a href="{{ url('/admin/requests/create') }}" style="margin-left:auto;color:#0a9a8f;text-decoration:underline;font-size:14px">打刻の修正・残業・休暇を申請する</a>
    </div>
    @if (! $m)
        <div style="color:#64748b">見られる社員がいません。</div>
    @else
        @php $s = $m['sum']; @endphp
        <div style="display:flex;flex-wrap:wrap;gap:8px;font-size:13.5px">
            @foreach ([['所定勤務日数', $s['scheduled_days'].' 日'], ['出勤日数', $s['worked_days'].' 日'], ['実労働', $hm($s['work']) ?: '0:00'], ['所定外', $hm($s['overtime']) ?: '0:00'], ['1日8時間超', $hm($s['over8']) ?: '0:00'], ['深夜', $hm($s['night']) ?: '0:00'], ['法定休日', $hm($s['legal_holiday']) ?: '0:00'], ['有給', $s['paid_days'].' 日'], ['欠勤', $s['absent_days'].' 日'], ['遅刻／早退', $s['late_count'].'／'.$s['early_count'].' 回']] as [$k, $v])
                <div style="background:#f1f8f7;border:1px solid #d5ebe8;border-radius:10px;padding:6px 12px"><span style="color:#5b7472">{{ $k }}</span> <b>{{ $v }}</b></div>
            @endforeach
        </div>
        @foreach ($m['month_issues'] as $t)
            <div style="background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;border-radius:10px;padding:8px 12px;font-size:14px">{{ $t }}</div>
        @endforeach
        <div style="overflow-x:auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px">
            <table style="width:100%;min-width:900px;border-collapse:collapse;font-size:13.5px">
                <tr style="background:#f8fafc;color:#475569">
                    @foreach (['日付', '', '予定', '出勤', '退勤', '休憩', '実労働', '所定外', '8h超', '深夜', '法定休日', '遅刻', '早退', '休暇・要確認'] as $h)
                        <th style="padding:7px;border-bottom:2px solid #e2e8f0;text-align:{{ $loop->last ? 'left' : 'right' }};white-space:nowrap">{{ $h }}</th>
                    @endforeach
                </tr>
                @foreach ($m['days'] as $d)
                    @php $bg = $d['kind'] === 'work' ? '#fff' : '#f8fafc'; $dc = $d['dow'] === '日' ? '#b91c1c' : ($d['dow'] === '土' ? '#1d4ed8' : '#0f172a'); @endphp
                    <tr style="background:{{ $bg }}">
                        <td style="{{ $td }};color:{{ $dc }}">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('n/j') }}（{{ $d['dow'] }}）</td>
                        <td style="{{ $td }};color:#64748b;font-size:12px">{{ $kinds[$d['kind']] }}</td>
                        <td style="{{ $td }};color:#64748b">{{ $d['plan']['start'] ? $d['plan']['start'].'〜'.$d['plan']['end'] : '' }}</td>
                        <td style="{{ $td }}">{{ $d['first_in'] }}</td>
                        <td style="{{ $td }}">{{ $d['last_out'] }}@if($d['working'])<span style="color:#0a9a8f">勤務中</span>@endif</td>
                        <td style="{{ $td }}">{{ $hm($d['break']) }}@if($d['auto_break'])<span title="休憩の打刻が無いので、勤務パターンの休憩を引きました" style="color:#64748b">*</span>@endif</td>
                        <td style="{{ $td }};font-weight:700">{{ $hm($d['work']) }}</td>
                        <td style="{{ $td }}">{{ $hm($d['overtime']) }}</td>
                        <td style="{{ $td }}">{{ $hm($d['over8']) }}</td>
                        <td style="{{ $td }}">{{ $hm($d['night']) }}</td>
                        <td style="{{ $td }}">{{ $hm($d['legal_holiday']) }}</td>
                        <td style="{{ $td }}">{{ $d['late'] ? $d['late'].'分' : '' }}</td>
                        <td style="{{ $td }}">{{ $d['early'] ? $d['early'].'分' : '' }}</td>
                        <td style="{{ $td }};text-align:left;white-space:normal">
                            @if($d['corrected'])<span style="background:#e0f2fe;color:#075985;border-radius:6px;padding:1px 7px;margin-right:4px">修正あり</span>@endif
                            @foreach ($d['leaves'] as $l)<span style="background:#dcfce7;color:#166534;border-radius:6px;padding:1px 7px;margin-right:4px">{{ $l }}</span>@endforeach
                            @foreach ($d['issues'] as $t)<span style="color:#b91c1c;margin-right:6px">{{ $t }}</span>@endforeach
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
        <div style="font-size:12.5px;color:#64748b;line-height:1.7">
            時間は 時:分。打刻は丸めず、秒を足してから分にしています（切り捨て）。「*」は休憩の打刻が無く、勤務が6時間以上だったので勤務パターンの休憩を引いた日です。
            所定外は、出勤日は所定の時間を超えた分、休日は働いた時間すべて。「8h超」は1日8時間を超えた分（法定休日の勤務は「法定休日」に入れます。週40時間を超えた分は数えていません）。深夜は 22:00〜翌5:00。
        </div>
    @endif
</x-filament-panels::page>
