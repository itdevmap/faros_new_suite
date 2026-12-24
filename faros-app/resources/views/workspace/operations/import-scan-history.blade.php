@php
    $historyAccounts = $accounts->keyBy('id');
@endphp
<x-ui.card title="Riwayat Dokumen Bank" icon="clock" class="ops-workflow-history-card">
    <form method="get" class="control-filter">
        <input type="hidden" name="tab" value="Riwayat">
        <input type="hidden" name="environment" value="{{ $environment }}">
        <label>Perusahaan<select name="company_id"><option value="">Semua yang diizinkan</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(($filters['company_id'] ?? '') == $c->id)>{{ $c->company_code }}</option>@endforeach</select></label>
        <label>Rekening<select name="account_id"><option value="">Semua rekening</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(($filters['account_id'] ?? '') == $a->id)>{{ $a->bank_code }} / {{ $a->last_six }} / {{ $a->environment }}</option>@endforeach</select></label>
        <label>Pemeriksaan
            <select name="status">
                <option value="">Semua status</option>
                @foreach(['quarantined' => 'Karantina', 'ready' => 'Siap diproses', 'rejected' => 'Ditolak'] as $status => $label)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        @if(request()->filled('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
        <button class="control-button" type="submit">Filter</button>
    </form>
    <div class="control-scroll workspace-compact-scroll statement-history-scroll" role="region" aria-label="Riwayat dokumen bank" tabindex="0">
        <table class="ops-document-table statement-history-table" data-statement-history data-table-single-line>
            <thead><tr><th scope="col">Dokumen</th><th scope="col">Diterima (WIB)</th><th scope="col">Rekening</th><th scope="col">Scan</th><th scope="col">Parsing</th><th scope="col">Tahap</th><th scope="col">Rincian</th></tr></thead>
            <tbody>
                @forelse($imports as $document)
                    @php
                        $scan = app(\App\Services\Intake\IntakeRuntime::class)->presentation($document);
                        $run = $document->latestParseRun;
                        $workflow = $workflowHistory[$document->id] ?? [];
                        $account = $historyAccounts->get($document->bank_account_id);
                        $filename = $document->original_filename ?: '#'.substr($document->id, 0, 8);
                        $active = $selectedImport?->id === $document->id;
                    @endphp
                    <tr data-statement-history-row @if($scan['poll'] || in_array($run?->status, ['queued', 'running'], true)) data-ops-job="{{ route('intake.status', $document->id) }}" @endif>
                        <td><span class="statement-history-name" title="{{ $filename }}">{{ $filename }}</span></td>
                        <td>{{ $scan['uploaded_at'] }}</td>
                        <td>{{ $account ? $account->bank_code.' · ••••'.$account->last_six : 'Rekening #'.$document->bank_account_id }}</td>
                        <td><span @class(['control-pill', 'yes' => $scan['security_state'] === 'CLEAN', 'no' => $scan['security_state'] === 'INFECTED']) data-ops-status>{{ $scan['security_label'] }}</span></td>
                        <td data-parser-status>{{ $run ? \App\Support\OperationMessage::status($run->status) : '—' }}</td>
                        <td><span class="ops-workflow-badge is-{{ $workflow['tone'] ?? 'neutral' }}">{{ $workflow['label'] ?? 'Belum siap review' }}</span></td>
                        <td><a class="control-button" aria-haspopup="dialog" @if($active) data-inbox-trigger="statement-history-detail" @endif
                                href="{{ \App\Support\StatementPage::documentUrl($document->id, 'Riwayat', scope: ['environment' => $environment] + request()->query()) }}">Lihat Rincian</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="ops-empty">Tidak ada dokumen sesuai akses dan filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="control-pagination">{{ $imports->links() }}</div>
</x-ui.card>
