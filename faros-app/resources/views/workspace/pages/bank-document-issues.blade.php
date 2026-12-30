<x-ui.card title="Temuan Rekonsiliasi Bank" icon="alert" class="bank-document-panel" id="selisih-bank-sap"
    data-bank-issue-panel data-source-revision="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
    @php
        $issueAccount = $documentIssues['account'] ?? null;
        $from = $documentIssues['from'] ?? $start;
        $until = $documentIssues['until'] ?? $end;
        $filterScope = request()->only('company_id', 'source_id');
    @endphp
    @if($issueAccount)
        @if(Gate::allows('faros', ['ar.view', $issueAccount->company_id]) || Gate::allows('faros', ['ap.view', $issueAccount->company_id]))
            <a class="control-button" href="{{ route('bank.z-payments.index', ['account_id' => $issueAccount->id, 'period_start' => $from, 'period_end' => $until]) }}">Usulan IP/OP</a>
        @endif
        @if($documentIssues['selectedTransaction'] ?? null)
            <div class="control-filter" data-bank-findings-context>
                <span>Temuan untuk mutasi #{{ substr($documentIssues['selectedTransaction']->id, 0, 8) }}</span>
                <a class="control-link" data-premium-nav href="{{ route('workspace.show', $filterScope + ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $issueAccount->id, 'snapshot_id' => ($documentIssues['snapshot'] ?? null)?->id, 'cutoff' => $until, 'period_start' => $from, 'period_end' => $until, 'bank_transaction_id' => $documentIssues['selectedTransaction']->id]) }}">Kembali ke Matching</a>
                <a class="control-link" data-premium-nav href="{{ request()->fullUrlWithQuery(['bank_transaction_id' => null, 'sap_document_page' => null]) }}">Semua temuan</a>
            </div>
        @endif
        <form method="get" action="{{ route('workspace.show', ['module' => 'bank']) }}#selisih-bank-sap" class="control-filter bank-document-filters">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @foreach($filterScope as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <label>Rekening
                <select name="account_id" required>
                    @foreach($filterAccounts->sortBy([['bank_code', 'asc'], ['id', 'asc']]) as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $issueAccount->id)>{{ $option->bank_code }} •{{ $option->last_six }} · {{ $option->currency_code }} · {{ $companies->firstWhere('id', $option->company_id)?->company_code }}</option>
                    @endforeach
                </select>
            </label>
            <input type="hidden" name="period_start" value="{{ $from }}">
            <input type="hidden" name="period_end" value="{{ $until }}">
            <label>Invoice
                <select name="invoice_module">
                    <option value="">Semua AR/AP</option>
                    <option value="ar" @selected($documentIssues['invoiceModule'] === 'ar')>AR</option>
                    <option value="ap" @selected($documentIssues['invoiceModule'] === 'ap')>AP</option>
                </select>
            </label>
            <button type="submit" class="control-button control-primary">Tampilkan temuan</button>
            <button type="submit" name="document_period" value="latest" class="control-button" formnovalidate>Periode tersedia</button>
        </form>
    @endif
    @if(isset($documentIssues['reloadUrl']))
        <div class="control-feedback" role="status" data-bank-issue-pending data-refresh-url="{{ $documentIssues['reloadUrl'] }}">
            <span data-bank-issue-message>Bukti SAP sedang diperiksa. Temuan akan tampil otomatis.</span>
            <a href="{{ $documentIssues['reloadUrl'] }}" class="control-button">Muat ulang temuan</a>
        </div>
    @elseif(isset($documentIssues['message']))
        <p class="control-feedback" role="status" data-bank-issue-result>{{ $documentIssues['message'] }}</p>
    @else
        @php
            $issueSnapshot = $documentIssues['snapshot'];
            $bankContext = ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $issueAccount->id,
                'snapshot_id' => $issueSnapshot->id, 'cutoff' => $until, 'period_start' => $from,
                'period_end' => $until, 'issue_evidence' => 1];
            $glContext = config('v2.matching') && config('v2.matching_workbench')
                ? $bankContext : array_replace($bankContext, ['tab' => 'Bank-to-GL']);
            $documentContext = ['company_id' => $issueAccount->company_id, 'source_id' => $issueAccount->sap_data_source_id,
                'cutoff' => $until, 'currency' => $issueAccount->currency_code];
            $money = fn ($amount) => app(\App\Support\OperationalDashboard::class)->money($amount, $issueAccount->currency_code);
            $rows = $documentIssues['rows'];
        @endphp
        <section class="bank-document-results" id="selisih-sap" aria-labelledby="selisih-sap-title" data-bank-document-observations data-bank-issue-result>
            <header class="bank-document-results-heading">
                <h3 id="selisih-sap-title">Outstanding invoice Open sesuai nominal mutasi</h3>
                <span class="bank-document-count" role="status">
                    {{ $rows->total() }} temuan
                    @if(isset($documentIssues['preparedAt']))
                        &middot; Diperiksa {{ \Carbon\CarbonImmutable::parse($documentIssues['preparedAt'])->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB
                    @endif
                </span>
            </header>
            @if($rows->total())
                <div class="control-scroll bank-document-table-scroll" role="region" aria-labelledby="selisih-sap-title" tabindex="0">
                    <table class="bank-document-table" data-bank-document-table>
                        <thead>
                            <tr>
                                <th scope="col">Mutasi bank</th>
                                <th scope="col">Jurnal SAP</th>
                                <th scope="col">Invoice Open terkait</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $issue)
                                @include('workspace.pages.bank-document-issue-row')
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($rows->hasPages())
                    <div class="control-pagination">{{ $rows->onEachSide(1)->fragment('selisih-bank-sap')->links() }}</div>
                @endif
                @if($documentIssues['zeroBalances'] || $documentIssues['unknownBalances'])
                    <p class="bank-document-meta">
                        @if($documentIssues['zeroBalances'])
                            <span>{{ $documentIssues['zeroBalances'] }} invoice Open dengan saldo SAP nol.</span>
                        @endif
                        @if($documentIssues['unknownBalances'])
                            <span>{{ $documentIssues['unknownBalances'] }} invoice Open dengan outstanding SAP belum terverifikasi.</span>
                        @endif
                    </p>
                @endif
            @else
                <p class="bank-document-empty">{{ ($documentIssues['selectedTransaction'] ?? null) ? 'Tidak ada temuan invoice Open dengan outstanding sesuai nominal mutasi ini.' : 'Tidak ada invoice Open yang memenuhi kriteria pada filter ini.' }}</p>
            @endif
        </section>
    @endif
</x-ui.card>
