<x-filament-widgets::widget>
    <x-filament::section>
        @php
            $btn = ['in' => ['出勤', '#0a9a8f'], 'break_start' => ['休憩開始', '#d97706'], 'break_end' => ['休憩終了', '#0369a1'], 'out' => ['退勤', '#475569']];
            $kinds = ['work' => '出勤日', 'holiday' => '所定休日', 'legal_holiday' => '法定休日'];
        @endphp
        <div style="display:flex;flex-wrap:wrap;gap:18px;align-items:center;justify-content:space-between">
            <div>
                <div style="font-size:13px;color:#5b7472">{{ \Illuminate\Support\Carbon::parse($date)->format('Y年n月j日') }}（{{ $day['dow'] }}）・{{ $kinds[$plan['kind']] ?? '' }}@if($plan['start'])・予定 {{ $plan['start'] }}〜{{ $plan['end'] }}@endif</div>
                <div style="font-size:30px;font-weight:800;color:#0b3b38;letter-spacing:.02em" wire:poll.30s>{{ now()->format('H:i') }}</div>
                <div style="font-size:14px">{{ $employee->name }} さん ・ いまは <b>{{ $stateLabel }}</b></div>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
                @foreach ($btn as $type => [$label, $color])
                    @php $ok = in_array($type, $allowed, true); @endphp
                    <button type="button" wire:click="punch('{{ $type }}')" wire:loading.attr="disabled" @disabled(! $ok)
                        style="min-width:108px;padding:14px 18px;border-radius:12px;border:0;font-size:16px;font-weight:800;color:#fff;background:{{ $ok ? $color : '#cbd5e1' }};cursor:{{ $ok ? 'pointer' : 'not-allowed' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
        <div style="margin-top:14px;font-size:13.5px;color:#334155">
            今日の打刻：
            @forelse ($day['punches'] as $p)
                <span style="display:inline-block;margin-right:12px">{{ \App\Models\Punch::typeLabel($p->type) }} <b>{{ $p->at->format('H:i:s') }}</b>@if($p->source === 'correction')（修正）@endif</span>
            @empty
                <span style="color:#64748b">まだありません</span>
            @endforelse
        </div>
        <div style="margin-top:6px;font-size:12px;color:#64748b">打刻の時刻は丸めずに秒まで残します。押し忘れ・押し間違いは「勤怠の申請」の「打刻の修正」で直します。</div>
    </x-filament::section>
</x-filament-widgets::widget>
