@php
    $batchRows = $batchCases ?? $cases;
    $batchActions = ['submit' => 'Ajukan Review', 'review' => 'Review Bukti', 'approve' => 'Approve FAROS', 'return' => 'Kembalikan', 'reject' => 'Tolak Kasus'];
    if ($account ?? null) {
        $batchActions = array_filter($batchActions, fn ($action) => app(\App\Services\AccessControl::class)->allows(
            auth()->user(), 'bank.match.'.(in_array($action, ['return','reject'], true) ? 'review' : $action), $account->company_id,
        ), ARRAY_FILTER_USE_KEY);
    }
    $batchDefault = match (true) {
        isset($batchActions['approve']) && $batchRows->getCollection()->contains('status', 'reviewed') => 'approve',
        isset($batchActions['review']) && $batchRows->getCollection()->contains('status', 'submitted') => 'review',
        default => array_key_first($batchActions),
    };
@endphp
@if(config('v2.batch_actions') && $batchRows->count())
<details id="bank-batch-approval" class="v2-filters">
    <summary>Batch Approval · {{ $batchRows->total() }} kasus</summary>
    <form method="post" action="{{ route('bank.batches.store') }}" data-pending-form>
        @include('workspace.pages.v2.source-fields')
        <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div class="control-scroll">
            <table>
                <thead><tr><th>Pilih</th><th>Kasus</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($batchRows as $item)
                        <tr>
                            <td>
                                <input type="checkbox" name="items[{{ $loop->index }}][id]" value="{{ $item->id }}" aria-label="Pilih kasus {{ substr($item->id,0,8) }}" @disabled(!$batchActions)>
                                <input type="hidden" name="items[{{ $loop->index }}][version]" value="{{ $item->version }}" data-batch-version>
                            </td>
                            <td>#{{ substr($item->id,0,8) }} · {{ $item->cutoff }}</td>
                            <td>{{ $item->status === 'draft' ? 'Perlu Review' : \App\Support\OperationMessage::status($item->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($batchActions)
            <label>Aksi
                <select name="action" required>
                    @foreach($batchActions as $action => $label)
                        <option value="{{ $action }}" @selected($action === $batchDefault)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="control-button control-primary" data-pending-label="Memeriksa…">Jalankan Batch</button>
        @endif
    </form>
    <div class="control-pagination">{{ $batchRows->fragment('bank-batch-approval')->links() }}</div>
</details>
@endif
