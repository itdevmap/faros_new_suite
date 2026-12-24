<div class="ops-review-overview">
    <div class="ops-review-document">
        <strong>{{ $selectedImport->original_filename ?: '#'.substr($selectedImport->id, 0, 8) }}</strong>
        <div class="ops-review-badges">
            @if($selectedImport->scan_status === 'skipped')<span class="control-pill">Antivirus dinonaktifkan</span>@endif
            @if($selectedWorkflow)
                <span class="ops-workflow-badge is-{{ $selectedWorkflow['tone'] }}">{{ $selectedWorkflow['label'] }}</span>
            @endif
            @if($selectedEvidence)
                <span @class(['control-pill', 'yes' => $selectedEvidence['validation']['validated'], 'no' => ! $selectedEvidence['validation']['validated']])>
                    {{ $selectedEvidence['validation']['validated'] ? 'Validasi struktur & saldo lulus' : 'Bukti sumber belum lengkap' }}
                </span>
            @elseif($selectedStatement)
                <span class="control-pill no">Integritas bukti belum terverifikasi</span>
            @endif
        </div>
    </div>
    @if($selectedImport->hasAcceptedSecurity())
        <a class="control-button" href="{{ route('intake.download', $selectedImport->id) }}">Unduh dokumen asli</a>
    @else
        <span class="control-pill no">{{ $selectedImport->status === 'rejected' ? 'Dokumen ditolak' : 'Dokumen dikarantina' }}</span>
    @endif
</div>

@if($selectedEvidence)
    @php
        $display = app(\App\Support\OperationalDashboard::class);
        $currency = $selectedEvidence['account']->currency_code;
    @endphp
    <dl class="ops-review-facts">
        <div>
            <dt>Rekening</dt>
            <dd><span data-statement-review-bank>{{ $selectedEvidence['account']->bank_code }}</span> · <span data-statement-review-account>••••{{ $selectedEvidence['account']->last_six }} · {{ $currency }}</span></dd>
        </div>
        <div>
            <dt>{{ $uploadPeriod ? 'Periode validasi' : 'Periode' }}</dt>
            <dd>{{ $selectedStatement->period_start ?? 'Belum tersedia' }} — {{ $selectedStatement->period_end ?? 'Belum tersedia' }}</dd>
        </div>
        <div><dt>Saldo awal</dt><dd><span class="faros-amount">{{ $display->money($selectedStatement->opening_balance, $currency) }}</span></dd></div>
        <div><dt>Saldo akhir</dt><dd><span class="faros-amount">{{ $display->money($selectedStatement->closing_balance, $currency) }}</span></dd></div>
    </dl>
    @if($uploadPeriod['conflict'] ?? false)
        <p class="control-feedback error" role="alert" data-upload-period-conflict>Periode upload berbeda dari cakupan file. Periksa pilihan unduhan sebelum melanjutkan.</p>
    @endif
@endif
@if($parsePending)
    <p class="control-feedback" role="status">Parsing sedang berjalan. Perbarui status setelah proses selesai untuk melihat tindakan yang tersedia.</p>
@elseif($selectedWorkflow['blocker'] ?? null)
    <p class="control-feedback" role="status">{{ $selectedWorkflow['blocker'] }} Administrator dapat menyesuaikan akses perusahaan di Otorisasi &amp; Audit.</p>
@elseif($selectedWorkflow && ! in_array(true, $actionAbilities, true))
    <p class="control-caption" role="status">{{ $selectedWorkflow['next'] }}</p>
@endif
@if($selectedStatement)
    @include('workspace.operations.statement-review-actions')
@endif
