@if($selectedImport)
    @php
        $inboxRows = array_slice($selectedEvidence['rows'] ?? [], 0, 5);
        $pdf = $selectedImport->format === 'pdf';
        $inspectionTool = $pdf ? 'PDF OCR Review' : 'Spreadsheet Mapping';
        $scanClean = $selectedImport->scan_status === 'clean';
        $workflowState = $selectedWorkflow['state'] ?? null;
        $canInspect = $scanClean && ! in_array($workflowState, ['submitted', 'reviewed', 'approved', 'superseded'], true)
            && in_array($inspectionTool, $definition['inbox_tools'], true);
        $showInspection = $canInspect && request()->boolean('inspect');
        $showDetail = !$showInspection && (request()->boolean('document_detail') || request()->boolean('inspect'));
        $returnToDetail = $showInspection && request()->boolean('document_detail');
        $scan = app(\App\Services\Intake\IntakeRuntime::class)->presentation($selectedImport);
    @endphp
    <x-ui.statement-inbox-dialog id="inbox-document-detail" title="Detail Dokumen" :auto-open="$showDetail"
        data-inbox-clear="document_detail inspect import_id statement_id rows_page pdf_page"
        :data-ops-job="$showDetail && ($scan['poll'] || $parsePending) ? route('intake.status', $selectedImport->id) : null"
        data-statement-detail-status>
            @php($documentLabel = $selectedImport->original_filename ?? '#'.substr($selectedImport->id, 0, 8))
            <div class="statement-inbox-file">
                <h3>{{ $documentLabel }}</h3>
                <p>{{ strtoupper($selectedImport->format) }} · {{ number_format($selectedImport->size_bytes / 1024, 1) }} KB · #{{ substr($selectedImport->id, 0, 8) }}</p>
            </div>

            <div class="statement-inbox-actions" data-inbox-document-actions>
                @if($canInspect)
                    <a class="control-button control-primary" data-inbox-trigger="inbox-document-inspection" aria-haspopup="dialog"
                        href="{{ \App\Support\StatementPage::documentUrl($selectedImport->id, $tab, true, ['document_detail' => 1] + request()->query()) }}">
                        <x-ui.icon :name="$pdf ? 'search' : 'grid'" :size="18"/> {{ $pdf ? 'Periksa PDF / OCR' : 'Mapping CSV / Excel' }}
                    </a>
                @endif
                @if($selectedStatement && in_array($workflowState, ['submitted', 'reviewed'], true))
                    <a class="control-button" href="{{ \App\Support\StatementPage::reviewUrl($selectedStatement->id) }}">
                        <x-ui.icon name="check-circle" :size="18"/>
                        Buka Review &amp; Approval
                    </a>
                @endif
                @if($scan['poll'] || $parsePending)
                    <button type="button" class="control-button" data-refresh-preview>Perbarui status</button>
                @endif
                @if($scan['retry_ready'] && in_array($selectedImport->company_id, $uploadIds, true))
                    <form method="post" action="{{ route('intake.retry', ['import' => $selectedImport->id, 'return_tab' => $tab]) }}" data-pending-form>
                        @include('workspace.pages.v2.source-fields')
                        <button type="submit" class="control-button control-primary" data-pending-label="Mengantrekan…">Ulangi Scan</button>
                    </form>
                @endif
            </div>

            <dl class="statement-inbox-facts">
                <div>
                    <dt>Pemeriksaan keamanan</dt>
                    <dd data-statement-scan-label aria-live="polite">{{ $scan['security_label'] }}</dd>
                </div>
                <div>
                    <dt>Checksum sumber</dt>
                    <dd><code>{{ substr($selectedImport->checksum, 0, 16) }}</code></dd>
                </div>
                @if($scanClean)
                    <div>
                        <dt>Lampiran</dt>
                        <dd><a class="control-link" href="{{ route('intake.download', $selectedImport->id) }}">Unduh dokumen asli</a></dd>
                    </div>
                @endif
            </dl>
            @if($scan['reason_code'])
                <p class="control-feedback" role="status">{{ $scan['error_message'] }}</p>
            @endif
            @if($selectedWorkflow)
                <p class="statement-inbox-validation"><span class="ops-workflow-badge is-{{ $selectedWorkflow['tone'] }}">{{ $selectedWorkflow['label'] }}</span></p>
            @endif
            @if($selectedStatement && $actionAbilities['submit'])
                @include('workspace.operations.statement-review-actions', ['compactApproval' => true, 'workflowActions' => ['submit'], 'workflowReturn' => ['return_tab' => $tab]])
            @endif

            @if($pdf && $scanClean)
                <details class="ops-details statement-inbox-preview">
                    <summary>Pratinjau PDF</summary>
                    <div class="ops-pdf-preview" data-private-preview>
                        <p role="status" data-preview-loading>Memuat halaman sumber...</p>
                        <img src="{{ route('parsing.preview', ['import'=>$selectedImport->id, 'page'=>1]) }}" alt="Halaman pertama dokumen terpilih" loading="lazy" data-private-pdf-image>
                        <p role="alert" data-preview-error hidden>Pratinjau belum tersedia. Unduh dokumen asli atau buka pemeriksaan PDF.</p>
                    </div>
                </details>
            @endif

            <section class="statement-inbox-extraction" aria-labelledby="inbox-extraction-title">
                <h3 id="inbox-extraction-title">Hasil Pembacaan</h3>
                @if($parseError)
                    <p class="control-feedback error" role="alert">{{ $parseError }}</p>
                @endif
                @if($selectedEvidence)
                    <p class="statement-inbox-validation">
                        <span class="control-pill">{{ $selectedEvidence['validation']['validated'] ? 'Validasi sumber lulus' : 'Perlu pemeriksaan' }}</span>
                        <span>{{ count($selectedEvidence['rows']) }} baris</span>
                    </p>
                @endif
                @if($inboxRows)
                    @include('workspace.pages.statement-document-rows', ['documentRows' => $inboxRows])
                @elseif(!$parseError)
                    <p class="statement-inbox-muted">{{ $scanClean ? 'Belum ada hasil pembacaan untuk dokumen ini.' : 'Hasil pembacaan tersedia setelah pemeriksaan keamanan dan parsing selesai.' }}</p>
                @endif
            </section>
    </x-ui.statement-inbox-dialog>
    @if($showInspection)
        <x-ui.statement-inbox-dialog id="inbox-document-inspection" :title="$pdf ? 'Periksa PDF / OCR' : 'Mapping CSV / Excel'"
            :auto-open="true" :data-inbox-clear="$returnToDetail ? 'inspect rows_page pdf_page' : 'inspect document_detail import_id statement_id rows_page pdf_page'"
            :data-inbox-return="$returnToDetail ? 'inbox-document-detail' : null">
            @include('workspace.operations.statement-review', ['inlineInboxInspection' => true])
        </x-ui.statement-inbox-dialog>
    @endif
@endif
