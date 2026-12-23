@php
    $extraFilters = ['evidence_type', 'due_state', 'aging_bucket', 'payment_from', 'payment_to', 'amount_min', 'amount_max', 'workflow_status', 'sap_status', 'payment_state'];
    $hasExtraFilters = request()->anyFilled($extraFilters) || request('sort', 'date') !== 'date' || request('direction') === 'asc';
    $activeStatus = $f['matching_status'] ?? null;
@endphp
<aside class="ar-card ar-filters">
    <div class="ar-card-title">
        <h2><x-ui.icon name="search" :size="18"/>Filter Dokumen</h2>
        <a data-premium-nav href="{{ route('workspace.show', ['module' => $module, 'mode' => 'operational', 'tab' => $tab, 'cutoff' => $cutoff, 'currency' => $currency, 'balance_basis' => $basis] + \Illuminate\Support\Arr::only($f, ['analysis_from', 'analysis_to', 'snapshot_id', 'source_id'])) }}">Reset</a>
    </div>
    @include('workspace.pages.invoice-workspace-search')
    <form id="ar-list-filters" method="get">
        <input type="hidden" name="balance_basis" value="{{ $basis }}">
        <input type="hidden" name="mode" value="operational">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="cutoff" value="{{ $cutoff }}">
        @if(!empty($summary['invoice_balance_counts']) && !empty($f['balance_finding']))
            <input type="hidden" name="balance_finding" value="{{ $f['balance_finding'] }}">
        @endif
        @foreach(['date_from', 'date_to', 'analysis_from', 'analysis_to', 'search', 'document_key'] as $field)
            @if(isset($f[$field]))
                <input type="hidden" name="{{ $field }}" value="{{ $f[$field] }}">
            @endif
        @endforeach
        @include('workspace.pages.invoice-filter-scope')
        @include('workspace.pages.invoice-partner-filter', ['label' => $partnerLabel, 'options' => $partnerOptions])
        <label>{{ $tab === $paymentTab ? 'Status Matching' : 'Status invoice' }}
            <select name="matching_status">
                <option value="">Semua Status</option>
                @foreach($filterLabels as $status => $label)
                    @php($count = $statusFilterCounts[$status] ?? 0)
                    @continue(!$count && $activeStatus !== $status)
                    <option value="{{ $status }}" @selected($activeStatus === $status)>{{ $label }}{{ !$count ? ' (0 hasil)' : '' }}</option>
                @endforeach
            </select>
        </label>
        <details class="ar-advanced-filters">
            <summary>Filter lanjutan @if($hasExtraFilters)<span class="ar-filter-active">Aktif</span>@endif</summary>
            <div class="ar-advanced-fields">
                @if($tab !== $paymentTab)
                    @include('workspace.pages.invoice-evidence-filter')
                @endif
                @if($currentBasis)
                    <label>Jatuh Tempo
                        <select name="due_state">
                            <option value="">Semua Jadwal</option>
                            @foreach(['OVERDUE'=>'Lewat jatuh tempo','DUE_TODAY'=>'Jatuh tempo tgl snapshot','DUE_SOON'=>'Due Soon (7 hari)','NOT_YET_DUE'=>'Belum jatuh tempo','DUE_DATE_UNVERIFIED'=>'Tanggal belum lengkap'] as $code => $label)
                                <option value="{{ $code }}" @selected(request('due_state') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label>Aging Bucket
                    <select name="aging_bucket">
                        <option value="">Semua Aging</option>
                        @foreach($bucketLabels as $bucket => $label)
                            <option value="{{ $bucket }}" @selected(request('aging_bucket') === $bucket)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="ar-date-filter">
                    <span>Tanggal Payment</span>
                    <input type="date" name="payment_from" value="{{ request('payment_from') }}" aria-label="Tanggal payment dari">
                    <input type="date" name="payment_to" value="{{ request('payment_to') }}" aria-label="Tanggal payment sampai">
                </div>
                <label>Mata Uang
                    <input name="currency" value="{{ $currency }}" pattern="[A-Z]{3}" maxlength="3" aria-label="Mata uang ISO, contoh IDR">
                </label>
                <div class="ar-advanced-field">
                    <span>Nominal ({{ $currency }})</span>
                    <div class="ar-amount-filter">
                        <input name="amount_min" value="{{ request('amount_min') }}" placeholder="Min" inputmode="decimal" aria-label="Nominal minimum">
                        <input name="amount_max" value="{{ request('amount_max') }}" placeholder="Maks" inputmode="decimal" aria-label="Nominal maksimum">
                    </div>
                </div>
                <label>Workflow FAROS
                    <select name="workflow_status">
                        <option value="">Semua Workflow</option>
                        <option value="NO_REVIEW" @selected(request('workflow_status') === 'NO_REVIEW')>Belum ada review</option>
                        @foreach($caseStatus as $code => $label)
                            <option value="{{ $code }}" @selected(request('workflow_status') === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>SAP Status
                    <select name="sap_status">
                        <option value="">Semua Status SAP</option>
                        @foreach(['OPEN','CLOSED','CANCELED','UNKNOWN','ACTIVE'] as $status)
                            <option @selected(request('sap_status') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Urutkan
                    <select name="sort">
                        @foreach(['date'=>'Tanggal','invoice'=>'No Invoice','due'=>'Jatuh Tempo','amount'=>'Nilai Dokumen','open'=>'Outstanding','score'=>'Skor'] as $code => $label)
                            <option value="{{ $code }}" @selected(request('sort', 'date') === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Arah
                    <select name="direction">
                        <option value="desc">Terbesar / Terbaru</option>
                        <option value="asc" @selected(request('direction') === 'asc')>Terkecil / Terlama</option>
                    </select>
                </label>
                @if($tab === $paymentTab)
                    <label>Status Payment
                        <select name="payment_state">
                            <option value="">Semua</option>
                            @foreach(['UNAPPLIED'=>'Belum dialokasikan','PARTIALLY_APPLIED'=>'Sebagian dialokasikan','APPLIED'=>'Sudah dialokasikan','PENDING_VERIFICATION'=>'Menunggu verifikasi'] as $code => $label)
                                <option value="{{ $code }}" @selected(request('payment_state') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </div>
        </details>
        <button type="submit" class="control-button control-primary">Terapkan Filter</button>
    </form>
</aside>
