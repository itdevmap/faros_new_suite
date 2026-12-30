<table class="control-table">
    <thead><tr><th>Tanggal</th><th>Mutasi</th><th>Jurnal SAP</th><th>Nominal alokasi</th></tr></thead>
    <tbody>
        @foreach($allocations as $allocation)
            <tr>
                <td>{{ $allocation['date'] }}</td>
                <td>
                    @if($linkMutations ?? false)
                        <a class="control-link" data-premium-nav href="{{ route('workspace.show', [
                            'module' => 'bank', 'tab' => 'Matching', 'account_id' => $account->id,
                            'bank_transaction_id' => $allocation['mutation_id'], 'period_start' => $allocation['date'],
                            'period_end' => $allocation['date'], 'source_id' => $account->sap_data_source_id,
                        ]) }}">#{{ substr($allocation['mutation_id'], 0, 8) }}</a>
                    @else
                        #{{ substr($allocation['mutation_id'], 0, 8) }}
                    @endif
                </td>
                <td>JE {{ $allocation['gl_key'] }}</td>
                <td>{{ $money->money($allocation['amount'], $account->currency_code) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
