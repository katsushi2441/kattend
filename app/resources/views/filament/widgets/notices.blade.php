<x-filament-widgets::widget>
    <x-filament::section heading="知らせ" description="承認待ち・差し戻し・打刻漏れ・長い残業（今月と先月。締めた月は出しません）">
        @forelse ($items as $i)
            <a href="{{ $i['url'] }}" style="display:flex;gap:10px;align-items:baseline;padding:7px 2px;border-bottom:1px solid #eef2f1;text-decoration:none;color:#1e293b;font-size:14px">
                <span style="flex:none;font-size:12px;font-weight:800;color:#fff;background:{{ $i['color'] }};border-radius:999px;padding:2px 10px">{{ $i['kind'] }}</span>
                <span>{{ $i['text'] }}</span>
            </a>
        @empty
            <div style="color:#64748b;font-size:14px">いま知らせることはありません。</div>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
