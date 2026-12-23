<x-ui.card title="Riwayat Kasus & Snapshot" icon="clock" class="bank-case-history-card">
    <div class="control-scroll">
        <table>
            <thead><tr><th>Kasus / Versi</th><th>Cut-off / Mata uang</th><th>Status</th><th>Bukti</th></tr></thead>
            <tbody>
                @forelse($cases as $item)
                    <tr>
                        <td>#{{ substr($item->id, 0, 8) }} · v{{ $item->version }}</td>
                        <td>{{ $item->cutoff }} · {{ $item->currency_code }}</td>
                        <td>{{ \App\Support\OperationMessage::status($item->status) }}</td>
                        <td><a data-premium-nav class="control-link" href="{{ request()->fullUrlWithQuery(['case_id'=>$item->id, 'case_evidence'=>1]) }}">Buka Bukti</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="ops-empty">Belum ada kasus rekonsiliasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="control-pagination">{{ $cases->links() }}</div>
</x-ui.card>
