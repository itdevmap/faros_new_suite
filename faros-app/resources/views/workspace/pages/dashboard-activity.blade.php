@php($waiting = !isset($feed))
<div class="bank-dashboard-operations" data-dashboard-feed data-feed-revision="{{ $feedRevision ?? request()->attributes->get('faros.context')['revision'] ?? '' }}"
    @if($waiting) data-feed-pending data-feed-url="{{ $dashboardActivityUrl }}" aria-busy="true" @endif>
    <x-ui.card title="Temuan & Tindak Lanjut" icon="alert" data-dashboard-findings>
        <x-slot:action>@if($feed['details_url'] ?? null)<a data-premium-nav class="control-link" href="{{ $feed['details_url'] }}">Lihat semua{{ isset($feed['alert_count']) ? ' ('.$feed['alert_count'].')' : '' }}</a>@else<span class="control-caption">{{ $waiting ? 'Memuat' : 'Sesuai akses' }}</span>@endif</x-slot:action>
        <div class="bank-dashboard-feed-list">
            @forelse($feed['alerts'] ?? [] as $alert)
                <a data-premium-nav href="{{ $alert['url'] }}" class="bank-dashboard-finding"><span>{{ $alert['badge'] }}</span><div><strong>{{ $alert['label'] }}</strong><small>{{ $alert['context'] }}</small></div><x-ui.icon name="chevron"/></a>
            @empty<p class="bank-dashboard-empty">{{ $waiting ? 'Memuat temuan pada sumber dan periode terpilih...' : (($feed['alert_count'] ?? null) === null ? 'Temuan belum dapat ditampilkan untuk akses ini.' : 'Tidak ada temuan yang memerlukan tindakan pada pemeriksaan ini.') }}</p>@endforelse
        </div>
        @if($feed['notice'] ?? null)<p class="control-caption">{{ $feed['notice'] }}</p>@endif
        @if($waiting)<p class="control-feedback error" data-feed-error role="status" hidden>Temuan belum dapat dimuat. <button type="button" class="control-button" data-feed-retry>Coba lagi</button></p>@endif
    </x-ui.card>
    <x-ui.card title="Aktivitas Terbaru" icon="clock" data-dashboard-activity>
        <x-slot:action>@if($feed['activity_url'] ?? null)<a data-premium-nav class="control-link" href="{{ $feed['activity_url'] }}">Lihat riwayat</a>@endif</x-slot:action>
        <div class="bank-dashboard-feed-list"><table class="bank-dashboard-activity-table"><tbody>
            @forelse($feed['activity'] ?? [] as $activity)
                <tr><td><a data-premium-nav href="{{ $activity['url'] }}">{{ $activity['title'] }}</a><small>{{ $activity['company'] }}</small></td><td><time>{{ $activity['time'] }} WIB</time></td></tr>
            @empty<tr><td class="bank-dashboard-empty">{{ $waiting ? 'Memuat aktivitas...' : (($feed['alert_count'] ?? null) === null ? 'Aktivitas mengikuti izin pemeriksaan lintas modul.' : 'Belum ada aktivitas pemeriksaan pada sumber ini.') }}</td></tr>@endforelse
        </tbody></table></div>
    </x-ui.card>
</div>
