@if(isset($selectedEvidence['result']['period_confirmation']))
    <p class="control-feedback" data-period-provenance>Periode {{ $selectedStatement->period_start }} — {{ $selectedStatement->period_end }} berasal dari konfirmasi pilihan unduhan bank yang tersimpan di audit.</p>
@endif
@if(($selectedEvidence['validation']['checks']['account_identity'] ?? false) && ($selectedEvidence['result']['metadata']['account'] ?? null) !== strtoupper($selectedEvidence['account']->account_number))
    <p class="control-feedback" data-account-identity-confirmation>Perbedaan nol di depan nomor rekening telah dikonfirmasi untuk sumber ini dan dicatat dalam audit.</p>
@endif
@include('workspace.operations.derived-balances', ['balanceDerivation' => $selectedEvidence['result']['balance_derivation'] ?? null])
@if(($selectedEvidence['result']['auto_mapping']['layout'] ?? null) === 'maybank_23_v1')
    <p class="control-feedback" data-layout-provenance>CSV MAYBANK tanpa header dibaca menggunakan mapping yang dikonfirmasi pengguna dan tercatat pada audit dokumen ini.</p>
@endif
