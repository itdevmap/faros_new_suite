@php($arAuto=app(\App\Services\Reconciliation\ArMatchedApproval::class))
@foreach($runs as $arRun)
    @php($arAutoState=$arRun instanceof \App\Support\DocumentRunDisplay ? $arRun->automatic_review : $arAuto->state($arRun))
    @if($arAutoState['status']!=='not_requested')
    <section class="ar-automation-status" role="status" data-ar-automatic-review="{{ $arAutoState['status'] }}">
        <strong>AR Matched · Simpan, review &amp; approval otomatis</strong>
        <small>{{ $arRun->company_db }} · {{ $arRun->environment }} · Cut-off {{ $arRun->cutoff }} · {{ $arRun->currency_code }}</small>
        @if($arAutoState['status']==='completed')
            <span>Pemeriksaan otomatis selesai. Hasil yang lolos tersimpan sebagai Approved; item tertahan tetap dapat diperiksa pada tab Approval dan Exception &amp; Review.</span>
        @elseif($arAutoState['status']==='blocked')
            <span>Proses tertahan. {{ \App\Support\OperationMessage::forCode($arAutoState['reason_code']) }} Hasil yang sudah disetujui tetap tersimpan.</span>
        @else
            <span>Worker memproses invoice Matched yang buktinya lengkap. {{ $arAutoState['counts']['processed_groups']??0 }}/{{ $arAutoState['counts']['total_groups']??'—' }} kelompok selesai. Muat ulang untuk melihat kemajuan.</span>
        @endif
        @if($arAutoState['blocked_reasons']??[])
        <details><summary>{{ array_sum($arAutoState['blocked_reasons']) }} kelompok tertahan · lihat alasan</summary><ul>@foreach($arAutoState['blocked_reasons'] as $reason=>$count)<li>{{ $count }} kelompok: {{ \App\Support\OperationMessage::forCode($reason) }}</li>@endforeach</ul><small>Periksa bukti sumber atau kewenangan yang disebutkan sebelum melanjutkan.</small></details>
        @endif
        <small>Persetujuan FAROS mengikuti izin dan validasi sumber. Saldo SAP tidak dihitung ulang dari persetujuan ini.</small>
    </section>
    @endif
@endforeach
