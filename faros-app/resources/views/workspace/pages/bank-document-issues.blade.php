<x-ui.card title="Selisih Bank ↔ Dokumen SAP" icon="layers" class="bank-document-panel" id="selisih-bank-sap">
    @php
        $issueAccount = $documentIssues['account'] ?? null;
        $from = $documentIssues['from'] ?? $start;
        $until = $documentIssues['until'] ?? $end;
        $filterScope = request()->only('company_id', 'source_id');
        $sides = [
            'bank' => 'Bank Matched, AR/AP belum terhubung',
            'sap' => 'AR/AP Matched, Bank belum terhubung',
        ];
    @endphp
    @if($issueAccount)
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
            <label>Dari<input type="date" name="period_start" value="{{ $from }}" data-page-period-field required></label>
            <label>Sampai<input type="date" name="period_end" value="{{ $until }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
            <button type="submit" class="control-button control-primary">Tampilkan selisih</button>
            <button type="submit" name="document_period" value="latest" class="control-button" formnovalidate>Periode tersedia</button>
        </form>
    @endif
    @if(isset($documentIssues['message']))
        <p class="control-feedback" role="status">{{ $documentIssues['message'] }}</p>
    @else
        @php
            $issueSnapshot = $documentIssues['snapshot'];
            $bankContext = ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $issueAccount->id,
                'snapshot_id' => $issueSnapshot->id, 'cutoff' => $until];
            $glContext = config('v2.matching') && config('v2.matching_workbench')
                ? $bankContext : array_replace($bankContext, ['tab' => 'Bank-to-GL']);
            $documentContext = ['company_id' => $issueAccount->company_id, 'source_id' => $issueAccount->sap_data_source_id,
                'cutoff' => $until, 'currency' => $issueAccount->currency_code];
            $money = fn ($amount) => app(\App\Support\OperationalDashboard::class)->money($amount, $issueAccount->currency_code);
            $statusClass = fn ($status) => match ($status) {
                'Bank · Matched', 'Bank · Auto Matched' => 'is-matched',
                'Belum Matched di Bank' => 'is-missing',
                default => 'is-review',
            };
        @endphp
        <div class="bank-document-columns" data-bank-document-columns>
            @foreach($sides as $side => $title)
                @php
                    $rows = $documentIssues[$side];
                    $bankSide = $side === 'bank';
                    $statuses = $documentIssues[$bankSide ? 'documentStatuses' : 'bankStatuses'];
                @endphp
                <section class="bank-document-results" id="selisih-{{ $side }}" aria-labelledby="selisih-{{ $side }}-title" data-bank-document-issues="{{ $side }}">
                    <header class="bank-document-results-heading">
                        <div>
                            <h3 id="selisih-{{ $side }}-title">{{ $title }}</h3>
                            @if($statuses)
                                <ul class="bank-document-summary-status" role="list">
                                    @foreach($statuses as $status => $count)
                                        <li>{{ $count }} · {{ $status }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        <div class="bank-document-count"><strong>{{ $rows->total() }}</strong> temuan</div>
                    </header>
                    @if($rows->isEmpty())
                        <p class="bank-document-empty">{{ $bankSide ? 'Tidak ada selisih AR/AP pada mutasi berstatus Matched di Bank.' : 'Tidak ada hasil Matched AR/AP yang menunggu pasangan Bank dalam bukti periode ini.' }}</p>
                    @else
                        <ul class="bank-document-items" role="list">
                            @foreach($rows as $issue)
                                @php
                                    $hasDocumentRemainder = $bankSide && $issue['document_remaining'] !== null
                                        && \App\Support\Decimal::cmp($issue['document_remaining'], '0') > 0;
                                    $displayAmount = $bankSide
                                        ? ($hasDocumentRemainder ? $issue['document_remaining'] : $issue['amount'])
                                        : $issue['bank_remaining'];
                                    $amountLabel = $bankSide ? ($hasDocumentRemainder ? 'Sisa AR/AP' : 'Nominal GL') : 'Sisa mutasi';
                                @endphp
                                <li class="bank-document-item">
                                    <div class="bank-document-item-main">
                                        <div class="bank-document-item-status">
                                            @if($bankSide)
                                                <strong>{{ $issue['document_status'] }}</strong>
                                            @endif
                                            <span @class(['bank-document-status', $statusClass($issue['bank_status'])])>{{ $issue['bank_status'] }}</span>
                                            @if(! $bankSide && $issue['document_status'])
                                                <span class="bank-document-note">{{ $issue['document_status'] }}</span>
                                            @endif
                                        </div>
                                        <div class="bank-document-amount">
                                            <strong>{{ $money($displayAmount) }}</strong>
                                            <small>{{ $amountLabel }}</small>
                                        </div>
                                    </div>
                                    @include('workspace.pages.bank-document-evidence')
                                    @if($issue['transactions'] || ! empty($issue['candidate_transactions']))
                                        <div class="bank-document-evidence">
                                            @foreach($issue['transactions'] as $id)
                                                <a class="control-link" data-premium-nav href="{{ route('workspace.show', $bankContext + ['bank_transaction_id' => $id]) }}">Mutasi #{{ substr($id, 0, 8) }}</a>
                                            @endforeach
                                            @foreach($issue['candidate_transactions'] ?? [] as $id)
                                                <a class="control-link" data-premium-nav href="{{ route('workspace.show', $bankContext + ['bank_transaction_id' => $id]) }}">Kandidat #{{ substr($id, 0, 8) }}</a>
                                            @endforeach
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if($rows->hasPages())
                            <div class="control-pagination">{{ $rows->onEachSide(1)->fragment('selisih-'.$side)->links() }}</div>
                        @endif
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</x-ui.card>
