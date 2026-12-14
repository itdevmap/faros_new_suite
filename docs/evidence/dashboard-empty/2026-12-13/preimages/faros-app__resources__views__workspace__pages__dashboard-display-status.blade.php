@if(($dashboardDisplay['status'] ?? null) === 'PREPARING')
<div role="status" class="live-feedback" data-dashboard-display-pending>
    <span data-dashboard-display-message>Menyiapkan ringkasan dari bukti tersimpan. Halaman akan diperbarui otomatis; angka yang belum terverifikasi tetap belum tersedia.</span>
    <button type="button" class="control-button" data-dashboard-display-retry hidden>Coba muat ulang</button>
</div>
@elseif(($dashboardDisplay['status'] ?? null) === 'WORKER_REQUIRED')
<p role="status" class="live-feedback">Ringkasan memerlukan worker tampilan. Periksa status worker pada menu SAP / Riwayat.</p>
@elseif(($dashboardDisplay['status'] ?? null) === 'FAILED')
<p role="alert" class="live-feedback">Ringkasan belum dapat disiapkan. Periksa status worker pada menu SAP / Riwayat, lalu muat ulang untuk mencoba kembali.</p>
@elseif(!empty($dashboardDisplay['prepared_at']))
<p class="control-caption" data-dashboard-display-prepared>Ringkasan disiapkan {{ \Carbon\CarbonImmutable::parse($dashboardDisplay['prepared_at'])->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB. Hak akses dan perubahan bukti diperiksa setiap halaman dibuka.</p>
@endif
