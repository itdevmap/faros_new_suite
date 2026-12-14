@if($operational ?? false)
<section class="control-feedback" aria-label="Worker scan dan parsing" data-intake-worker>
    <div class="control-actions"><strong>Scan &amp; Parsing</strong><span class="control-pill">{{ $intakeWorker['label'] }}</span>
    @if($intakeWorker['supervised'])<span class="control-pill">Penjaga otomatis aktif</span>@endif
    @if($canManageIntakeWorker && $intakeWorker['can_start'])
        <form method="post" action="{{ route('intake.worker.start') }}" data-pending-form>@csrf
            <button class="control-button control-primary" data-pending-label="Mengaktifkan...">{{ $intakeWorker['running']?'Aktifkan Penjaga Worker':'Aktifkan Scan & Parsing' }}</button>
        </form>
    @endif
    <a class="control-link" href="{{ request()->fullUrl() }}" data-premium-nav>Periksa status</a></div>
    <p>{{ $intakeWorker['message'] }}</p>
    @if(!$canManageIntakeWorker && !$intakeWorker['running'])<p>Hubungi Admin untuk mengaktifkan worker dari halaman Rekening Koran ini. Dokumen tetap tersimpan; tidak perlu upload ulang.</p>@endif
</section>
@endif
