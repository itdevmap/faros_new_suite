<dialog id="closing-bank-details" class="control-dialog monthly-closing-dialog" aria-labelledby="closing-bank-title">
    <header><h2 id="closing-bank-title">Rekening Bank — bukti dan penyelesaian</h2><form method="dialog"><button class="control-button" autofocus>Tutup</button></form></header>
    <p class="management-footnote">Lengkapi rekening koran lalu selesaikan pasangan yang tertinggal di modul Bank. Kembali ke Closing dan tekan Periksa Closing untuk memperbarui hasil.</p>
    @if(!$report && !empty($closing['can_export']))<a class="control-button" href="{{ route('management.closing.export', $closingQuery + ['fingerprint' => $closing['fingerprint'], 'section' => 'bank']) }}">Unduh Data Bank CSV</a>@endif
    <div class="management-table"><table><thead><tr><th>Rekening / GL</th><th>Rekening koran</th><th>Mutasi</th><th>Penyelesaian</th></tr></thead><tbody>
        @forelse($closingPaper['banks'] as $bank)
            <tr><td>{{ $bank['label'] }}<small>{{ $bank['gl_account'] ?? 'GL belum tersedia' }} · Sumber #{{ $bank['source_id'] ?? '—' }}</small></td>
                <td><strong>{{ !empty($bank['period_covered']) && empty($bank['reason']) ? 'Periode lengkap' : 'Perlu dilengkapi' }}</strong>
                    @foreach($bank['periods'] as $period)<small>Disetujui {{ $dateLabel($period['from']) }} – {{ $dateLabel($period['to']) }}</small>@endforeach
                    @foreach($bank['missing_periods'] as $period)<small>Belum ada {{ $dateLabel($period['from']) }} – {{ $dateLabel($period['to']) }}</small>@endforeach
                    @if(!empty($bank['reason']))<small>{{ \App\Support\ManagementPage::reason($bank['reason']) }}</small>@endif
                </td>
                <td>{{ $bank['matched'] ?? 'Belum tersedia' }} / {{ $bank['total'] ?? 'Belum tersedia' }} Matched<small>Belum Matched {{ $bank['pending'] ?? 'Belum tersedia' }}</small></td>
                <td><a class="control-link" data-premium-nav href="{{ $closingModuleUrl('statements', ['account_id' => $bank['account_id']]) }}">Lengkapi rekening koran</a>
                    <a class="control-link" data-premium-nav href="{{ $closingModuleUrl('bank', ['account_id' => $bank['account_id'], 'tab' => 'Matching']) }}">Buka Matching</a>
                    <a class="control-link" data-premium-nav href="{{ $closingModuleUrl('bank', ['account_id' => $bank['account_id'], 'tab' => 'Bank-to-GL']) }}">Periksa Bank-to-GL</a></td>
            </tr>
        @empty<tr><td colspan="4">Belum ada rekening aktif. Periksa Master Data rekening bank untuk BU dan mata uang ini.</td></tr>@endforelse
    </tbody></table></div>
</dialog>
<dialog id="closing-document-details" class="control-dialog monthly-closing-dialog" aria-labelledby="closing-document-title">
    <header><h2 id="closing-document-title">AR / AP — saldo, bukti dan penyelesaian</h2><form method="dialog"><button class="control-button" autofocus>Tutup</button></form></header>
    <p class="management-footnote">Saldo closing mencakup seluruh invoice sampai cut-off, termasuk invoice lama. Analisis hanya berjalan setelah tombol diklik, melalui worker existing. Hasil yang masih berlaku dipakai kembali.</p>
    @if(!$report && !empty($closing['can_export']))<a class="control-button" href="{{ route('management.closing.export', $closingQuery + ['fingerprint' => $closing['fingerprint'], 'section' => 'documents']) }}">Unduh Data AR / AP CSV</a>@endif
    <div class="management-table"><table><thead><tr><th>Modul / Sumber</th><th>Bukti analisis</th><th>Outstanding ({{ $closingInput['currency'] }})</th><th>Perlu diperiksa</th><th>Penyelesaian</th></tr></thead><tbody>
        @forelse($closingPaper['documents'] as $document)
            <tr><td>{{ strtoupper($document['module']) }} · {{ $document['company_db'] }}<small>Sumber #{{ $document['source_id'] }}</small></td>
                <td>{{ $document['available'] ? 'Analisis tersedia' : 'Perlu analisis pada cut-off ini' }}@if($document['documents'] !== null)<small>{{ $document['documents'] }} invoice</small>@endif
                    @if($document['controls'])<small>Akun {{ implode(', ', $document['controls']) }}</small>@endif
                    @if($document['snapshot_id'])<small title="{{ $document['snapshot_id'] }}">{{ count($document['runs']) }} hasil analisis terhubung</small>@endif
                </td>
                <td><span class="faros-amount">{{ $fmt($document['open_amount']) }}</span>@if($document['open_count'] !== null)<small>{{ $document['open_count'] }} invoice Open · boleh diteruskan</small>@else<small>Menunggu bukti saldo.</small>@endif</td>
                <td>@if($document['available'])Closed {{ $document['closed_unmatched'] ?? 'Belum tersedia' }}<small>Saldo belum terbukti {{ $document['unknown'] ?? 'Belum tersedia' }}</small><small>Invoice berselisih {{ $document['discrepancy'] ?? 'Belum tersedia' }}</small>@else<span class="closing-result is-pending">Analisis diperlukan</span>@endif</td>
                <td><a class="control-link" data-premium-nav href="{{ $closingModuleUrl($document['module'], ['source_id' => $document['source_id']]) }}">Lihat invoice &amp; relasi</a>
                    @if(($document['closed_unmatched'] ?? 0) > 0)<a class="control-link" data-premium-nav href="{{ $closingModuleUrl($document['module'], ['source_id' => $document['source_id'], 'matching_status' => \App\Services\Reconciliation\ClosedInvoiceStatus::KEY]) }}">Periksa Closed belum terbukti</a>@endif
                    @if(($document['discrepancy'] ?? 0) > 0)<a class="control-link" data-premium-nav href="{{ $closingModuleUrl($document['module'], ['source_id' => $document['source_id'], 'matching_status' => 'DISCREPANCY']) }}">Periksa selisih</a>@endif
                    @if(!$report && !$document['available'] && !empty($closing['can_analyze'][$document['module']]))
                        <form method="post" action="{{ route('management.closing.analysis', ['module' => $document['module'], 'source' => $document['source_id']]) }}" data-pending-form>
                            @csrf
                            @foreach($closingQuery as $key => $value)
                                @if(is_array($value))@foreach($value as $member)<input type="hidden" name="{{ $key }}[]" value="{{ $member }}">@endforeach
                                @else<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                            @endforeach
                            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <button type="submit" class="control-button" data-pending-label="Meminta analisis...">Analisis saldo seluruh invoice {{ strtoupper($document['module']) }}</button>
                        </form>
                    @endif
                    @if(!$report && !empty($closing['can_sync']))<a class="control-link" data-premium-nav href="{{ $closingModuleUrl('sap', ['tab' => 'Sync Periode', 'source_id' => $document['source_id']]) }}">Periksa snapshot sumber</a>@endif
                </td>
            </tr>
        @empty<tr><td colspan="5">Belum ada sumber aktif. Periksa pengaturan sumber SAP untuk BU ini.</td></tr>@endforelse
    </tbody></table></div>
</dialog>
@if(!empty($closing['history']))
    <dialog id="closing-history" class="control-dialog monthly-closing-dialog" aria-labelledby="closing-history-title">
        <header><h2 id="closing-history-title">Riwayat pemeriksaan &amp; penutupan</h2><form method="dialog"><button class="control-button" autofocus>Tutup</button></form></header>
        <p class="management-footnote">Sepuluh catatan terbaru pada BU, bulan, environment dan mata uang ini. Riwayat lengkap tetap tersedia pada pilihan Riwayat laporan.</p>
        <div class="management-table"><table><thead><tr><th>Waktu</th><th>Jenis catatan</th><th>Pelaku</th><th>Data tersimpan</th></tr></thead><tbody>
            @foreach($closing['history'] as $entry)<tr>
                <td>{{ \Carbon\CarbonImmutable::parse($entry['captured_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                <td>{{ $entry['report_kind'] === \App\Services\Reporting\MonthlyClosing::KIND ? 'Penutupan periode' : 'Pemeriksaan' }}</td>
                <td>Pengguna #{{ $entry['creator_id'] }}</td>
                <td><a class="control-link" data-premium-nav href="{{ route('management.show', ['report' => $entry['id'], 'tab' => 'Closing Readiness']) }}">Buka catatan</a>
                    @if(!empty($closing['can_export']))<a class="control-link" href="{{ route('management.export', $entry['id']) }}" download>Unduh CSV</a>@endif</td>
            </tr>@endforeach
        </tbody></table></div>
    </dialog>
@endif
