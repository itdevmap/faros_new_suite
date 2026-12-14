@if(in_array($dashboardDisplay['status'] ?? null, ['PREPARING','REFRESHING'], true) || !empty($dashboardDisplay['bank_pending']))
<div role="status" class="live-feedback" data-dashboard-display-pending data-dashboard-bank-revision="{{ $dashboardDisplay['bank_revision'] ?? '' }}" data-dashboard-document-revision="{{ $dashboardDisplay['document_revision'] ?? '' }}">
    @if(($dashboardDisplay['status'] ?? null)==='REFRESHING')
    <strong data-dashboard-last-verified>Hasil terakhir terverifikasi {{ \Carbon\CarbonImmutable::parse($dashboardDisplay['prepared_at'])->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB tetap ditampilkan untuk sumber dan periode yang sama. {{ !empty($dashboardDisplay['refresh_error'])?'Pemeriksaan ulang belum berhasil; sistem akan mencoba kembali.':'Pemeriksaan ulang berjalan.' }}</strong>
    @endif
    <span data-dashboard-display-message>@if(($dashboardDisplay['status']??null)==='REFRESHING')Memperbarui ringkasan secara otomatis; hasil terakhir tetap terlihat sampai pemeriksaan selesai.@elseif(!empty($dashboardDisplay['bank_pending']))Bank Difference: {{ $dashboard['bank_difference_evidence']['paired'] }} / {{ $dashboard['bank_difference_evidence']['accounts'] }} rekening sudah dibandingkan. Rekening lain masih diperiksa worker. Hasil diperbarui otomatis; subtotal tetap parsial sampai bukti lengkap.@else Menyiapkan ringkasan dari bukti tersimpan. Halaman akan diperbarui otomatis; angka yang belum terverifikasi tetap belum tersedia.@endif</span>
    <button type="button" class="control-button" data-dashboard-display-retry>Coba periksa kembali</button>
</div>
@elseif(($dashboardDisplay['status'] ?? null) === 'WORKER_REQUIRED')
<p role="status" class="live-feedback">Ringkasan memerlukan worker tampilan. Periksa status worker pada menu SAP / Riwayat.</p>
@elseif(($dashboardDisplay['status'] ?? null) === 'FAILED')
<p role="alert" class="live-feedback">Ringkasan belum dapat disiapkan. Periksa status worker pada menu SAP / Riwayat, lalu muat ulang untuk mencoba kembali.</p>
@elseif(!empty($dashboardDisplay['prepared_at']))
<p class="control-caption" data-dashboard-display-prepared>Ringkasan disiapkan {{ \Carbon\CarbonImmutable::parse($dashboardDisplay['prepared_at'])->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB. Hak akses dan perubahan bukti diperiksa setiap halaman dibuka.</p>
@endif
@if(!empty($dashboardDisplay['partial']))
<p role="status" class="live-feedback" data-dashboard-partial>@if(!empty($dashboardDisplay['refresh_error']))Pemeriksaan ringkasan lengkap belum berhasil; komponen valid tetap ditampilkan. @endif Ringkasan parsial: saldo AR/AP yang sudah terverifikasi ditampilkan secara mandiri. Arus kas, budget, aktivitas dan alert belum merupakan ringkasan lengkap. Angka kosong tidak dianggap nol.</p>
@endif
@foreach(($dashboard['document_portfolio']??[]) as $module=>$portfolio)
    @if(in_array('ANALYSIS_CAPACITY_LIMIT',$portfolio['issues']??[],true))
    <p role="alert" class="live-feedback">Analisis {{ strtoupper((string)$module) }} mencapai batas memori pembacaan sumber. Saldo modul ini belum dapat dibuktikan; saldo modul lain yang sudah valid tetap ditampilkan. Periksa riwayat analisis {{ strtoupper((string)$module) }}.</p>
    @endif
    @if(in_array('ANALYSIS_QUEUE_RETRY_EXHAUSTED',$portfolio['issues']??[],true))
    <p role="alert" class="live-feedback">Analisis {{ strtoupper((string)$module) }} belum berhasil setelah pemulihan antrean. Periksa riwayat analisis pada menu Rekonsiliasi {{ strtoupper((string)$module) }}; angka yang belum terbukti tidak dianggap nol.</p>
    @elseif(in_array('ANALYSIS_MISSING',$portfolio['issues']??[],true))
    <p role="status" class="live-feedback">Analisis {{ strtoupper((string)$module) }} untuk sumber dan periode ini belum tersedia. Finance yang memiliki izin analisis perlu memeriksa sumbernya pada menu Rekonsiliasi {{ strtoupper((string)$module) }}.</p>
    @endif
@endforeach
