@extends('layouts.dashboard-v3')
@section('title', $tab === 'Closing Readiness' ? 'Closing' : 'Temuan & Tindak Lanjut')
@section('content')
@php
    $fmt = function ($value) {
        if ($value === null) return 'Belum tersedia';
        $parts = explode('.', (string) $value);
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $parts[0])
            .(isset($parts[1]) && trim($parts[1], '0') !== '' ? ','.rtrim($parts[1], '0') : '');
    };
    $labels = \App\Support\ManagementPage::LABELS;
    $reasonLabel = \App\Support\ManagementPage::reason(...);
    $companyNames = $companies->pluck('company_code', 'id');
    $selection = \App\Support\ManagementPage::query($input, $tab);
    $dashboardUrl = route('dashboard', \Illuminate\Support\Arr::except($selection, ['tab']));
    $dateLabel = fn ($date) => \Carbon\CarbonImmutable::parse($date)->locale('id')->translatedFormat('j M Y');
    $workspaceLink = fn ($module, $extra = []) => route('workspace.show', array_filter(array_replace([
        'module' => $module, 'environment' => $input['environment'], 'source_id' => $input['source_id'] ?? null,
        'currency' => $input['currency'], 'cutoff' => $input['cutoff'],
    ], in_array($module, ['ar', 'ap'])
        ? ['date_from' => $input['period_start'], 'date_to' => $input['cutoff']]
        : ['period_start' => $input['period_start'], 'period_end' => $input['cutoff']], $extra), fn ($value) => $value !== null && $value !== ''));
@endphp
<div class="management-reports" data-management-reports data-canonical-page="management-report" data-page-contract="faros.management.v3.1">
    <section class="v3-page-header ops-heading management-page-heading">
        <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon :name="$tab === 'Closing Readiness' ? 'check-circle' : 'shield'" :size="28"/></span>
        <div class="v3-heading-copy"><h1>{{ $tab === 'Closing Readiness' ? 'Closing' : 'Temuan & Tindak Lanjut' }}</h1></div>
        <a class="control-button" href="{{ $dashboardUrl }}" data-premium-nav>Kembali ke Dashboard</a>
    </section>
    @if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
    @if($error || session('report_error'))<p class="control-feedback control-error" role="alert">{{ $error ?? session('report_error') }}</p>@endif
    @if($errors->any())<div class="control-feedback control-error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @if($report)<p class="control-feedback">Laporan tersimpan. Nilai historis dipertahankan.
        <a href="{{ route('management.findings', $selection) }}" data-premium-nav>Buka data terbaru</a></p>@endif

    <section class="control-card management-workspace" data-management-frame>
        <form method="get" action="{{ $report ? route('management.show', $report) : ($tab === 'Closing Readiness' ? route('workspace.show', ['module' => 'closing']) : route('management.findings')) }}" class="management-filters" data-management-filter>
            <input type="hidden" name="environment" value="{{ $input['environment'] }}">
            @if(isset($input['source_id']) && $tab !== 'Closing Readiness')<input type="hidden" name="source_id" value="{{ $input['source_id'] }}">@endif
            <div class="management-filter-row">
                @if($tab === 'Closing Readiness')
                    <input type="hidden" name="tab" value="Closing Readiness">
                @else
                <label>Tampilkan
                    <select name="tab" data-management-category>
                        @foreach(\App\Services\Reporting\ManagementReports::TABS as $name)
                            <option value="{{ $name }}" @selected($tab === $name)>{{ $labels[$name] ?? $name }}</option>
                        @endforeach
                    </select>
                </label>
                @endif
                @if($tab === 'Closing Readiness' && !$report)
                    <label>BU<select name="company_ids[]" required>
                        @foreach($companies as $company)<option value="{{ $company->id }}" @selected($company->id === (int) ($input['company_ids'][0] ?? 0))>{{ $company->company_code }}</option>@endforeach
                    </select></label>
                @endif
                <label>Mata uang<input name="currency" value="{{ $input['currency'] }}" pattern="[A-Z]{3}" maxlength="3" required @disabled($report)></label>
                <label>Dari<input type="date" name="period_start" value="{{ $input['period_start'] }}" required @disabled($report)></label>
                <label>Sampai<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required @disabled($report)></label>
                <button type="submit" class="control-button control-primary">{{ $tab === 'Closing Readiness' ? 'Periksa Closing' : 'Terapkan' }}</button>
            </div>
            @if(!$report && $tab === 'Closing Readiness')
                <input type="hidden" name="sla_hours" value="{{ $input['sla_hours'] }}">
            @elseif(!$report)
                <details class="management-extra-filters" @if($errors->any()) open @endif>
                    <summary>Filter tambahan</summary>
                    <div class="management-extra-grid">
                        <label>Perusahaan<select name="company_ids[]" multiple size="3" required>
                            @foreach($companies as $company)<option value="{{ $company->id }}" @selected(in_array($company->id, $input['company_ids']))>{{ $company->company_code }}</option>@endforeach
                        </select></label>
                        <label>Akun kontrol AR (opsional)<input name="ar_control" value="{{ $input['ar_control'] }}" maxlength="64" placeholder="Otomatis dari hasil analisis"></label>
                        <label>Akun kontrol AP (opsional)<input name="ap_control" value="{{ $input['ap_control'] }}" maxlength="64" placeholder="Otomatis dari hasil analisis"></label>
                        <label>Batas waktu proses (jam)<input type="number" min="1" max="8760" name="sla_hours" value="{{ $input['sla_hours'] }}" required></label>
                    </div>
                </details>
            @endif
        </form>

        <div class="management-results-heading">
            <div><h2>{{ $labels[$tab] ?? $tab }}</h2>
                <p>{{ $dateLabel($input['period_start']) }} &ndash; {{ $dateLabel($input['cutoff']) }}
                    @if(!in_array($tab, ['Riwayat', 'Closing Readiness'])) &middot; {{ $rows->total() }} baris @endif
                    @if(!empty($analysis['captured_at'])) &middot; Diperiksa {{ \Carbon\CarbonImmutable::parse($analysis['captured_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB @endif
                </p>
            </div>
            <div class="management-report-actions" aria-label="Simpan & Ekspor">
                @if(!$report && $tab !== 'Closing Readiness')
                    <form method="post" action="{{ route('management.capture') }}" data-pending-form>
                        @csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        @foreach($input as $key => $value)
                            @if(is_array($value))@foreach($value as $member)<input type="hidden" name="{{ $key }}[]" value="{{ $member }}">@endforeach
                            @else<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                        @endforeach
                        <button type="submit" class="control-button" @disabled(!$analysis) data-pending-label="Menyimpan...">Simpan Snapshot</button>
                    </form>
                @elseif($report)
                    @if($canExport)<a class="control-button" href="{{ route('management.export', $report) }}" download>Unduh CSV</a>@endif
                @endif
            </div>
        </div>

        <div class="management-table" role="region" aria-label="{{ $labels[$tab] ?? $tab }}" tabindex="0">
            @if($tab === 'Riwayat')
                <table><thead><tr><th>Laporan</th><th>Batas data</th><th>Disimpan</th><th>Aksi</th></tr></thead><tbody>
                    @forelse($history as $item)<tr>
                        <td>Laporan tersimpan {{ $history->firstItem() + $loop->index }}</td>
                        <td>{{ $dateLabel($item->cutoff) }}</td>
                        <td>{{ \Carbon\CarbonImmutable::parse($item->captured_at, 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                        <td><a class="control-link" data-premium-nav href="{{ route('management.show', $item->id) }}">Buka laporan</a></td>
                    </tr>@empty<tr><td colspan="4" class="ops-empty">Belum ada laporan tersimpan yang dapat diakses pada filter ini.</td></tr>@endforelse
                </tbody></table>
            @else
                <table><thead><tr>
                    @if($tab === 'Bank')<th>Perusahaan / Rekening</th><th>Cakupan bukti</th><th>Saldo / Selisih GL</th><th>Mutasi terbukti</th><th>Tindak lanjut</th>
                    @elseif(in_array($tab, ['AR', 'AP']))<th>Perusahaan / Akun</th><th>Hasil analisis</th><th>Outstanding / Selisih GL</th><th>Dokumen</th><th>Tindak lanjut</th>
                    @elseif($tab === 'Exceptions')<th>Perusahaan</th><th>Modul</th><th>Referensi</th><th>Temuan</th><th>Tindak lanjut</th>
                    @elseif($tab === 'SLA')<th>Perusahaan / Modul</th><th>Status proses</th><th>Waktu berjalan</th><th>Batas waktu</th><th>Hasil</th>
                    @else<th>Perusahaan</th><th>Bank / AR / AP ({{ $input['currency'] }})</th><th>Cakupan</th><th>Catatan pemeriksaan</th><th>Kelengkapan</th>@endif
                </tr></thead><tbody>
                    @forelse($rows as $row)<tr>
                        @if($tab === 'Bank')
                            <td>{{ $companyNames[$row['company_id']] ?? 'Perusahaan #'.$row['company_id'] }}<small>Rekening #{{ $row['account_id'] }}</small></td>
                            <td><span class="management-state {{ $row['quality'] === 'VERIFIED' ? 'is-good' : 'is-warning' }}" title="{{ $row['quality'] }}">{{ $reasonLabel($row['quality']) }}</span><small>{{ $row['period_covered'] ? 'Periode tercakup' : 'Periode belum lengkap' }} &middot; {{ $row['unmatched'] }} dari {{ $row['transactions'] }} mutasi belum terbukti sebagai arus kas final</small></td>
                            <td><span class="faros-amount">{{ $fmt($row['balance']) }}</span><small>Selisih <span class="faros-amount">{{ $fmt($row['difference']) }}</span></small></td>
                            <td>Masuk <span class="faros-amount">{{ $fmt($row['receipts']) }}</span><small>Keluar <span class="faros-amount">{{ $fmt($row['payments']) }}</span></small></td>
                            <td><a class="control-link" data-premium-nav href="{{ $workspaceLink('bank', ['account_id' => $row['account_id']]) }}">Periksa Bank</a></td>
                        @elseif(in_array($tab, ['AR', 'AP']))
                            <td>{{ $companyNames[$row['company_id']] ?? 'Perusahaan #'.$row['company_id'] }}<small>{{ $row['company_db'] }}</small>
                                @if(($row['control_mode'] ?? null) === 'automatic')<small>Otomatis &middot; {{ count($row['controls']) }} akun</small><small>{{ implode(', ', $row['controls']) }}</small>
                                @else<small><x-ui.gl-account :code="$row['control']" :source-id="$row['source_id']" :snapshot-id="$row['snapshot_id'] ?? null" /></small>@endif</td>
                            <td><span class="management-state {{ $row['complete'] ? 'is-good' : 'is-warning' }}" title="{{ $row['reason'] }}">{{ $row['complete'] ? (($row['basis'] ?? null) === 'verified_invoice_analysis' ? 'Analisis tersedia' : 'Bukti terverifikasi') : $reasonLabel($row['reason']) }}</span>
                                @if(isset($row['open_count']))<small>{{ $row['open_count'] }} invoice masih Open</small>@endif</td>
                            <td><span class="faros-amount">{{ $fmt($row['open_amount']) }}</span><small>{{ ($row['basis'] ?? null) === 'verified_invoice_analysis' ? 'GL belum dibandingkan' : 'Selisih '.$fmt($row['difference']) }}</small></td>
                            <td>{{ $row['documents'] ?? 'Belum tersedia' }}<small>Belum terbukti {{ $row['unknown'] ?? 'Belum tersedia' }}</small></td>
                            <td><a class="control-link" data-premium-nav href="{{ $workspaceLink($row['module'], ['source_id' => $row['source_id'], 'control_account' => $row['control']]) }}">Periksa {{ $tab }}</a></td>
                        @elseif($tab === 'Exceptions')
                            <td>{{ $companyNames[$row['company_id']] ?? 'Perusahaan #'.$row['company_id'] }}</td>
                            <td>{{ ['bank' => 'Bank', 'ar' => 'Piutang (AR)', 'ap' => 'Utang (AP)', 'scope' => 'Sumber data'][$row['module']] ?? strtoupper($row['module']) }}</td>
                            <td>@if(str_starts_with($row['reason'], 'DOCUMENT_')){{ $row['count'] ?? '—' }} {{ isset($row['source_id']) ? 'invoice / sumber #'.$row['source_id'] : 'sumber' }}
                                @elseif(str_starts_with($row['reason'], 'WORKFLOW_'))Proses rekonsiliasi
                                @elseif($row['module'] === 'bank')Rekening #{{ $row['entity_id'] }}
                                @elseif(in_array($row['module'], ['ar', 'ap']))Sumber #{{ $row['entity_id'] }}
                                @else Pengaturan perusahaan @endif</td>
                            <td title="{{ $row['reason'] }}">{{ $row['display_reason'] ?? $reasonLabel($row['reason']) }}</td>
                            <td>@if(in_array($row['module'], ['bank', 'ar', 'ap']))
                                @php
                                    $target = str_starts_with($row['reason'], 'WORKFLOW_') || $row['entity_id'] === null ? [] : [$row['module'] === 'bank' ? 'account_id' : 'source_id' => $row['entity_id']];
                                @endphp
                                <a class="control-link" data-premium-nav href="{{ $workspaceLink($row['module'], $target) }}">Periksa {{ strtoupper($row['module']) }}</a>
                                @else Lengkapi pengaturan melalui administrator @endif</td>
                        @elseif($tab === 'SLA')
                            <td>{{ $companyNames[$row['company_id']] ?? 'Perusahaan #'.$row['company_id'] }} &middot; {{ strtoupper($row['module']) }}</td>
                            <td>{{ ['draft' => 'Belum selesai', 'submitted' => 'Menunggu pemeriksaan', 'reviewed' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'matched' => 'Matched', 'changes_requested' => 'Perlu perbaikan', 'rejected' => 'Ditolak'][$row['status']] ?? 'Perlu diperiksa' }}</td>
                            <td>{{ $row['status'] === 'matched' ? 'Pencocokan selesai' : $row['elapsed_hours'].' jam' }}</td><td>{{ $row['threshold_hours'] }} jam</td>
                            <td><span class="management-state {{ $row['status'] !== 'matched' && $row['breached'] ? 'is-warning' : 'is-good' }}">{{ $row['status'] === 'matched' ? 'Matched' : ($row['breached'] ? 'Melewati batas' : 'Dalam batas') }}</span></td>
                        @else
                            @php
                                $companyInvoices = array_filter($analysis['operational_findings']['documents'] ?? [], fn ($document) => $document['company_id'] === $row['company_id']);
                                $invoiceAmount = function ($module) use ($companyInvoices) {
                                    $values = array_column(array_filter($companyInvoices, fn ($document) => $document['module'] === $module), 'open_amount');
                                    return !$values || in_array(null, $values, true) ? null : \App\Support\Decimal::sum($values);
                                };
                            @endphp
                            <td>{{ $row['company_code'] }}</td>
                            <td><span class="faros-amount">{{ $fmt($row['bank_balance']) }}</span><small>AR <span class="faros-amount">{{ $fmt(isset($analysis['operational_findings']) ? $invoiceAmount('ar') : $row['ar_open']) }}</span> &middot; AP <span class="faros-amount">{{ $fmt(isset($analysis['operational_findings']) ? $invoiceAmount('ap') : $row['ap_open']) }}</span></small>
                                @if(isset($analysis['operational_findings']))<small>AR/AP dari analisis invoice; saldo bank memakai bukti kas final.</small>@endif</td>
                            <td>{{ $row['bank_accounts'] }} rekening<small>{{ $row['sources'] }} sumber</small></td><td>{{ $row['exceptions'] }}</td>
                            <td><span class="management-state {{ $row['status'] === 'READY_IN_SELECTED_SCOPE' ? 'is-good' : 'is-warning' }}">{{ $reasonLabel($row['status']) }}</span></td>
                        @endif
                    </tr>@empty<tr><td colspan="5" class="ops-empty">{{ $analysis === null ? 'Bukti belum tersedia. Periksa filter dan sumber data.' : 'Tidak ada data pada filter ini.' }}</td></tr>@endforelse
                </tbody></table>
            @endif
        </div>
        <div class="management-pagination">{{ $tab === 'Riwayat' ? $history->links() : $rows->links() }}</div>
        @if($tab === 'Exceptions' && $analysis && empty($analysis['operational_findings']))
            @php
                $noteCount = count($analysis['exceptions']) - count(\App\Support\ManagementPage::actionable($analysis['exceptions']));
            @endphp
            @if($noteCount)<p class="management-footnote">{{ $noteCount }} catatan pengaturan atau proses yang sudah Matched tidak dihitung sebagai temuan. Rinciannya tetap tersedia pada pilihan AR, AP, dan Batas waktu proses.</p>@endif
        @elseif(in_array($tab, ['AR', 'AP']))
            <p class="management-footnote">Akun dan saldo invoice mengikuti analisis sumber yang terverifikasi. Filter akun boleh dikosongkan untuk seluruh akun dalam sumber. Bukti perbandingan GL dan persetujuan diperiksa terpisah.</p>
        @endif
        @if(in_array($tab, ['Bank', 'Exceptions']))<p class="management-footnote">Kekurangan bukti tidak otomatis berarti terlambat. Keterlambatan mengikuti jadwal kewajiban rekening yang sudah diatur.</p>@endif
        <p class="management-footnote">Nilai yang belum terbukti ditampilkan sebagai Belum tersedia. Menyimpan laporan tidak mengubah status rekonsiliasi atau persetujuan.</p>
    </section>
</div>
@endsection
