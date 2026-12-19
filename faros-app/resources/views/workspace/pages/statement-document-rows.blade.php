@if(count($documentRows))
    @php($amounts = app(\App\Support\OperationalDashboard::class))
    <div class="control-scroll workspace-compact-scroll" role="region" aria-label="Mutasi dokumen" tabindex="0">
        <table data-inbox-extraction>
            <thead><tr><th scope="col">Tanggal</th><th scope="col">Keterangan</th><th scope="col">Kredit</th><th scope="col">Debit</th><th scope="col">Saldo</th></tr></thead>
            <tbody>
                @foreach($documentRows as $row)
                    <tr>
                        <td>{{ $row['date'] ?? 'Belum tersedia' }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td><span class="faros-amount">{{ $amounts->amount($row['credit'] ?? null) }}</span></td>
                        <td><span class="faros-amount">{{ $amounts->amount($row['debit'] ?? null) }}</span></td>
                        <td><span class="faros-amount">{{ $amounts->amount($row['balance'] ?? null) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@if($showDocumentPagination ?? false)
    <div class="control-pagination">{{ $documentRows->links() }}</div>
@endif
