@if($snapshot && $account)
@php($openingState=app(\App\Services\Reconciliation\BankGlOpeningEvidence::class)->state($snapshot->id))
@php($openingBusy=in_array($openingState['status'],['queued','running'],true))
@php($openingInvalid=($gc['opening_reason_code'] ?? null)==='SAP_BANK_GL_PROOF_INVALID')
@if(!($gc['history_complete'] ?? false) || $openingBusy || $openingState['status'] === 'failed')
<div id="bank-gl-opening" class="bank-gl-opening-status" data-gl-opening data-status="{{ $openingInvalid && ! $openingBusy ? 'unverified' : $openingState['status'] }}" data-status-url="{{ route('bank.gl-opening.status',$snapshot->id) }}">
    <p role="status" data-gl-opening-label>
        @if($openingInvalid && ! $openingBusy)
            Bukti saldo awal GL belum dapat diverifikasi. Pasangan mutasi dan jurnal tetap tersedia.
        @elseif($openingState['status']==='completed')
            Bukti saldo GL berhasil diperiksa sampai {{ $openingState['verified_through'] ?? $snapshot->period_end }}.
        @elseif($openingBusy)
            {{ $openingState['status']==='queued'?'Menunggu worker SAP':'Membaca riwayat jurnal SAP' }} · {{ $openingState['progress']??0 }}%
        @elseif($openingState['status']==='failed')
            Pengambilan saldo awal GL tertahan.
        @else
            Saldo akhir GL menunggu bukti saldo awal atau riwayat jurnal.
        @endif
    </p>
    @if($openingBusy)<progress max="100" value="{{ $openingState['progress']??0 }}" aria-label="Progres pengambilan saldo GL" data-gl-opening-progress></progress>@endif
    @if(($openingState['reason']??null)==='SAP_BANK_GL_PERIOD_CHANGED')<p>Jurnal periode di SAP sudah berubah sejak snapshot ini. Jalankan sync periode terbaru terlebih dahulu; jangan gunakan saldo lama dengan mutasi yang berubah.</p>
    @elseif(($openingState['reason']??null)==='SAP_BANK_GL_WORKER_STOPPED')<p>Worker SAP belum memproses antrean atau terhenti. Jalankan kembali FAROS beserta worker SAP; antrean yang sama akan dilanjutkan tanpa membuat permintaan ganda.</p>
    @elseif($openingState['status']==='failed')<p>Periksa koneksi dan worker SAP. Kode pemeriksaan: {{ $openingState['reason']??'SAP_BANK_GL_PREPARATION_FAILED' }}</p>@endif
    @if(app(\App\Services\AccessControl::class)->allows(auth()->user(),'sap.sync.execute',$account->company_id))
    <form method="post" action="{{ route('bank.gl-opening.prepare') }}" data-pending-form>
        @include('workspace.pages.v2.source-fields')
        <input type="hidden" name="snapshot_id" value="{{ $snapshot->id }}">
        <input type="hidden" name="account_id" value="{{ $account->id }}">
        <input type="hidden" name="balance_date" value="{{ $bankGlAnalysis['comparison']['window'][1] ?? $cutoff }}">
        @if($bankGlRange ?? null)
            <input type="hidden" name="period_start" value="{{ $bankGlRange[0] }}">
            <input type="hidden" name="period_end" value="{{ $bankGlRange[1] }}">
        @endif
        @if($bankGlAnalysis['statement_id'] ?? null)<input type="hidden" name="statement_snapshot_id" value="{{ $bankGlAnalysis['statement_id'] }}">@endif
        <button class="control-button control-primary" type="submit" data-pending-label="Mengantrekan…" @disabled($openingBusy)>{{ $openingState['status']==='failed'?'Coba Lagi':'Ambil Saldo GL dari SAP' }}</button>
    </form>
    @endif
</div>
@endif
@endif
