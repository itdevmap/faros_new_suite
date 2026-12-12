@if(($capabilities['reconcile'] ?? false) && $selectedRun
    && collect($selectedData['down_payment_evidence'] ?? [])->contains(fn ($advance) => !empty($advance['source_key']) && empty($advance['settlement_verified']))
    && app(\App\Services\AccessControl::class)->allows(auth()->user(), 'sap.sync.execute', $selectedRun->company_id))
    <form method="post" action="{{ route('documents.down-payment-lookup', [$advanceModule, $selected->id]) }}" data-dp-lookup>
        @csrf
        <p role="status" data-dp-lookup-status hidden></p>
        <ul data-dp-lookup-results hidden></ul>
    </form>
@endif
