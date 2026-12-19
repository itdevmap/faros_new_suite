@php
    $uploadPeriod = $selectedEvidence['result']['upload_period'] ?? null;
    $reviewTitle = match ($selectedWorkflow['state'] ?? null) {
        'submitted' => 'Review Dokumen',
        'reviewed' => 'Approval Dokumen',
        default => 'Bukti Persetujuan',
    };
@endphp
<x-ui.statement-inbox-dialog id="statement-review-details" :title="$reviewTitle" :auto-open="true"
    data-inbox-clear="statement_id import_id rows_page pdf_page document_detail inspect" data-statement-review-modal>
    @if($selectedEvidence['result']['metadata']['synthetic'] ?? false)
        <p class="control-feedback" role="note">Dokumen sintetis Testing.</p>
    @endif
    @if($parseError)
        <p class="control-feedback error" role="alert">{{ $parseError }}</p>
    @endif
    @include('workspace.operations.statement-review-summary', ['compactApproval' => true, 'workflowActions' => ['review', 'return', 'approve']])

    @if($selectedEvidence)
        <x-ui.statement-review-section title="Validasi Sumber" icon="shield" :disclosure="true"
            :hint="count(array_filter($selectedEvidence['validation']['checks'])).'/'.count($selectedEvidence['validation']['checks']).' lulus'">
            @include('workspace.operations.statement-validation-checks')
            @if($uploadPeriod)
                <p class="ops-note" data-upload-period-summary>Periode upload {{ $uploadPeriod['start'] }} — {{ $uploadPeriod['end'] }}</p>
                <p class="ops-note" data-source-file-period>Periode asli file {{ $uploadPeriod['source_period']['start'] ?? '—' }} — {{ $uploadPeriod['source_period']['end'] ?? '—' }}</p>
            @endif
            @include('workspace.operations.statement-source-provenance')
        </x-ui.statement-review-section>
        <x-ui.statement-review-section title="Mutasi Dokumen" icon="layers" :disclosure="true"
            :hint="$parsedRows->total().' baris'" :open="request()->filled('rows_page')">
            @include('workspace.pages.statement-document-rows', ['documentRows' => $parsedRows, 'showDocumentPagination' => true])
        </x-ui.statement-review-section>
    @endif
    @if($selectedWorkflow)
        <x-ui.statement-review-section title="Jejak Persetujuan" icon="clock" :disclosure="true" :open="true">
            @include('workspace.operations.workflow-status', ['workflow' => $selectedWorkflow, 'compact' => false])
        </x-ui.statement-review-section>
    @endif
</x-ui.statement-inbox-dialog>
