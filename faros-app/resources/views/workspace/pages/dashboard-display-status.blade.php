@if(in_array($dashboardDisplay['status'] ?? null, ['PREPARING','REFRESHING','FAILED','WAITING_MEMORY'], true))
<p role="status" class="live-feedback" data-dashboard-display-pending data-dashboard-display-state="{{ $dashboardDisplay['status'] }}" data-dashboard-document-revision="{{ $dashboardDisplay['document_revision'] ?? '' }}">
    <span data-dashboard-display-message>{{ match (true) {
        ($dashboardDisplay['status'] ?? null) === 'WAITING_MEMORY' => 'FAROS akan memeriksa kembali ringkasan secara otomatis.',
        ($dashboardDisplay['status'] ?? null) === 'FAILED', !empty($dashboardDisplay['refresh_error']) => 'Pembaruan tertunda. FAROS akan memeriksa kembali.',
        !empty($dashboardDisplay['partial']) => 'Sebagian ringkasan sudah tersedia. Rincian lainnya sedang disiapkan.',
        ($dashboardDisplay['status'] ?? null) === 'REFRESHING' => 'Sedang memperbarui ringkasan.',
        default => 'Sedang menyiapkan ringkasan.',
    } }}</span>
    @if(($dashboardDisplay['status'] ?? null) === 'WAITING_MEMORY' && !empty($dashboardDisplay['data']))
        <span>Angka yang sudah diperiksa tetap ditampilkan.</span>
    @endif
</p>
@elseif(($dashboardDisplay['status'] ?? null) === 'WORKER_REQUIRED')
<p role="status" class="live-feedback">Persiapan ringkasan sedang tidak aktif.</p>
@endif
@foreach(($dashboard['document_portfolio']??[]) as $module=>$portfolio)
    @if(in_array('ANALYSIS_CAPACITY_LIMIT',$portfolio['issues']??[],true))
    <p role="alert" class="live-feedback">Analisis {{ strtoupper((string)$module) }} mencapai batas memori pembacaan sumber. Saldo modul ini belum dapat dibuktikan; saldo modul lain yang sudah valid tetap ditampilkan. Periksa riwayat analisis {{ strtoupper((string)$module) }}.</p>
    @endif
    @if(in_array('ANALYSIS_QUEUE_RETRY_EXHAUSTED',$portfolio['issues']??[],true))
    <p role="alert" class="live-feedback">Analisis {{ strtoupper((string)$module) }} belum berhasil setelah pemulihan antrean. Periksa riwayat analisis pada menu Rekonsiliasi {{ strtoupper((string)$module) }}; angka yang belum terbukti tidak dianggap nol.</p>
    @elseif(in_array('ANALYSIS_MISSING',$portfolio['issues']??[],true))
    <p role="status" class="live-feedback">Analisis {{ strtoupper((string)$module) }} belum tersedia. Buka menu Rekonsiliasi {{ strtoupper((string)$module) }} untuk melihat rinciannya.</p>
    @endif
@endforeach
