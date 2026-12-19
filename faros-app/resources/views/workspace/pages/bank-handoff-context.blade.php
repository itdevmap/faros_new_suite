@if($handoff ?? null)
<section class="control-feedback" aria-label="Mutasi Bank terkait" data-bank-handoff>
    <strong>Mutasi Bank terkait</strong>
    <span>{{ $handoff['transaction']->transaction_date }} · <span class="faros-amount">{{ app(\App\Support\OperationalDashboard::class)->money($handoff['remaining'], $handoff['transaction']->currency_code) }}</span></span>
    @if($handoff['transaction']->reference)<span>{{ $handoff['transaction']->reference }}</span>@endif
    <a class="control-link" href="{{ route('workspace.show', ['module'=>'bank', 'mode'=>'operational', 'tab'=>'Matching', 'account_id'=>$handoff['account']->id, 'bank_transaction_id'=>$handoff['transaction']->id, 'snapshot_id'=>$handoff['run']->sap_snapshot_id, 'cutoff'=>$handoff['run']->cutoff]) }}">Buka mutasi asal</a>
</section>
@endif
@include('workspace.pages.payment-posting-status', ['postingCase' => $case ?? null])
