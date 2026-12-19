@if($selectedImport)
    @php
        $scan = app(\App\Services\Intake\IntakeRuntime::class)->presentation($selectedImport);
        $uploadPeriod = app(\App\Services\Parsing\StatementUploadPeriod::class)->read($selectedImport);
        $latestRun = $parseRuns->first();
    @endphp
    <x-ui.statement-inbox-dialog id="statement-history-detail" title="Rincian Riwayat Dokumen" :auto-open="true"
        data-inbox-clear="document_detail inspect import_id statement_id rows_page pdf_page"
        :data-ops-job="$scan['poll'] || $parsePending ? route('intake.status', $selectedImport->id) : null" data-statement-detail-status>
        <div class="statement-history-detail-header">
            <div class="statement-inbox-file">
                <h3>{{ $selectedImport->original_filename ?: '#'.substr($selectedImport->id, 0, 8) }}</h3>
                <p>#{{ substr($selectedImport->id, 0, 8) }} · {{ strtoupper($selectedImport->format) }} · {{ $selectedImport->source === 'gmail' ? 'Gmail' : 'Upload manual' }} · {{ $selectedImport->environment }}</p>
            </div>
            <div class="statement-inbox-actions">
                @if($selectedImport->scan_status === 'clean')
                    <a class="control-button" href="{{ route('intake.download', $selectedImport->id) }}">Unduh Dokumen Asli</a>
                @endif
                @if($scan['poll'] || $parsePending)
                    <button type="button" class="control-button" data-refresh-preview>Perbarui Status</button>
                @endif
            </div>
        </div>
        <dl class="statement-inbox-facts">
            <div><dt>Diterima (WIB)</dt><dd>{{ $scan['uploaded_at'] }}</dd></div>
            <div><dt>Periode upload</dt><dd data-upload-history-period>{{ $uploadPeriod ? $uploadPeriod['start'].' — '.$uploadPeriod['end'] : 'Belum diisi' }}</dd></div>
            <div><dt>Pemeriksaan keamanan</dt><dd data-statement-scan-label>{{ $scan['security_label'] }}</dd></div>
            <div><dt>Mulai scan (WIB)</dt><dd>{{ $scan['scan_started_at'] ?? '—' }}</dd></div>
            <div><dt>Selesai scan (WIB)</dt><dd>{{ $scan['scan_finished_at'] ?? '—' }}</dd></div>
            <div><dt>Checksum sumber</dt><dd><code>{{ substr($selectedImport->checksum, 0, 16) }}</code></dd></div>
        </dl>
        @if($scan['error_message'])<p class="control-feedback" role="status">{{ $scan['error_message'] }} @if($manage && $scan['reason_code']) <code>{{ $scan['reason_code'] }}</code> @endif</p>@endif
        @if($parseError)<p class="control-feedback error" role="alert">{{ $parseError }}</p>@endif

        @if($selectedWorkflow)
            <x-ui.statement-review-section title="Jejak Persetujuan" icon="check-circle" :disclosure="true" :open="true">
                @include('workspace.operations.workflow-status', ['workflow' => $selectedWorkflow, 'compact' => false, 'historyReceipt' => true])
            </x-ui.statement-review-section>
        @endif
        @if($latestRun)
            <x-ui.statement-review-section title="Riwayat Parsing" icon="layers" :disclosure="true" :open="$parsePending || $latestRun->status === 'failed'" :hint="$parseRuns->count().' percobaan'">
                @include('workspace.operations.parse-progress', ['progressRun' => $latestRun, 'readOnlyProgress' => true])
                <div class="control-scroll" role="region" aria-label="Percobaan parsing" tabindex="0">
                    <table>
                        <thead><tr><th scope="col">Run</th><th scope="col">Waktu (WIB)</th><th scope="col">Status</th><th scope="col">Hasil</th></tr></thead>
                        <tbody>
                            @foreach($parseRuns as $run)
                                <tr><td>#{{ substr($run->id, 0, 8) }}</td><td>{{ $run->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }}</td><td>{{ \App\Support\OperationMessage::status($run->status) }}</td><td>{{ \App\Support\OperationMessage::forCode($run->error_code) ?: '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.statement-review-section>
        @endif
        @if($parsedRows->total())
            <x-ui.statement-review-section title="Mutasi Dokumen" icon="statement" :disclosure="true" :hint="$parsedRows->total().' baris'" :open="request()->filled('rows_page')">
                @include('workspace.pages.statement-document-rows', ['documentRows' => $parsedRows, 'showDocumentPagination' => true])
            </x-ui.statement-review-section>
        @endif
    </x-ui.statement-inbox-dialog>
@endif
