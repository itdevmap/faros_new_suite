@php
    $accountsById = $accounts->keyBy('id');
    $clearSelection = ['import_id' => null, 'statement_id' => null, 'rows_page' => null, 'pdf_page' => null, 'document_detail' => null, 'inspect' => null];
    $queueLabels = \App\Services\Parsing\StatementWorkflowView::QUEUES;
@endphp
<x-ui.card title="Antrean Review & Approval" icon="check-circle">
    <nav class="statement-queue-filters" aria-label="Tahap review dan approval">
        @foreach($queueLabels as $stage => $label)
            <a @class(['control-button', 'control-primary' => $workflowStage === $stage])
                href="{{ request()->fullUrlWithQuery($clearSelection + ['workflow_stage' => $stage, 'page' => null]) }}"
                @if($workflowStage === $stage) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <div class="control-scroll workspace-compact-scroll" role="region" aria-label="Daftar dokumen untuk review dan approval" tabindex="0">
        <table aria-label="Antrean review dan approval" data-statement-review-sources>
            <thead>
                <tr>
                    <th scope="col">Dokumen</th>
                    <th scope="col">Rekening</th>
                    <th scope="col">Tahap</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($imports as $document)
                    @php
                        $account = $accountsById->get($document->bank_account_id);
                        $active = $selectedImport?->id === $document->id;
                        $workflow = $workflowHistory[$document->id] ?? [];
                        $documentUrl = request()->fullUrlWithQuery(array_replace($clearSelection, ['import_id' => $document->id])).'#statement-review-details';
                        $action = match ($workflow['action'] ?? null) {
                            'review' => 'Buka untuk Review',
                            'approve' => 'Buka untuk Approval',
                            default => 'Lihat Bukti',
                        };
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $document->original_filename ?: '#'.substr($document->id, 0, 8) }}</strong>
                            <small>#{{ substr($document->id, 0, 8) }} · {{ $document->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</small>
                        </td>
                        <td>
                            @if($account)
                                {{ $account->bank_code }} · ••••{{ $account->last_six }} · {{ $account->currency_code }}
                            @else
                                Rekening #{{ $document->bank_account_id }}
                            @endif
                        </td>
                        <td><span class="ops-workflow-badge is-{{ $workflow['tone'] ?? 'neutral' }}">{{ $workflow['label'] ?? 'Belum siap review' }}</span></td>
                        <td>
                            <a @class(['control-button', 'control-primary' => $active || isset($workflow['action'])])
                                href="{{ $documentUrl }}" aria-haspopup="dialog"
                                @if($active) data-inbox-trigger="statement-review-details" @endif>
                                {{ $action }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="ops-empty">
                        {{ $workflowStage === 'mine' ? 'Tidak ada dokumen yang menunggu tindakan Anda.' : 'Tidak ada dokumen pada tahap ini.' }}
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="control-pagination">{{ $imports->links() }}</div>
</x-ui.card>

@if($selectedImport)
    @include('workspace.pages.statement-review-dialog')
@endif
