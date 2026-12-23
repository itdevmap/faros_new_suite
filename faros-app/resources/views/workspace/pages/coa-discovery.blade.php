@php
    $result = $discoveryResult;
    $counts = $result['counts'] ?? $discoveryProgress['counts'] ?? $discoveryLatest?->after_data['counts'] ?? [];
    $pending = in_array($discoveryProgress['status'] ?? null, ['queued', 'running', 'discovering'], true);
    $failed = ($discoveryProgress['status'] ?? null) === 'failed' || $discoveryLatest?->action === 'sap_discovery.failed';
    $summarySource = $result['source_id'] ?? $discoveryRun?->sap_data_source_id ?? $discoveryLatest?->entity_id;
    $filters = array_intersect_key($filter, array_flip(['q', 'status', 'bank_id'])) + array_filter(['page' => request()->integer('page')]);
    $sourceRevision = request()->attributes->get('faros.context')['revision'] ?? '';
    $messages = [
        'invalid_coa' => 'Identitas GL tidak bisa diverifikasi',
        'ambiguous_bank' => 'Lebih dari satu bank cocok',
        'unknown_bank' => 'Nama bank belum cocok dengan Master Bank aktif',
        'inactive_gl' => 'Akun GL nonaktif atau dibekukan di SAP',
        'ineligible_gl' => 'Status, kategori, atau fungsi GL belum memenuhi syarat',
        'unproven_identity' => 'Nomor rekening atau identitas kartu perlu dilengkapi',
        'unproven_currency' => 'Mata uang rekening perlu dibuktikan',
        'conflicting_coa' => 'Lebih dari satu CoA mengklaim identitas yang sama',
        'conflicting_gl' => 'GL sudah terhubung atau identitasnya ganda',
        'conflicting_identity' => 'Rekening existing memiliki data atau mapping berbeda',
        'inactive_master' => 'Master existing nonaktif',
        'ambiguous_card' => 'Identitas kartu existing perlu diverifikasi',
    ];
@endphp
@if($pending)
    <p class="control-caption" role="status" data-coa-status-url="{{ route('master.discovery.status', $discoveryRun->id) }}">
        {{ ($discoveryProgress['status'] ?? null) === 'discovering' ? 'Snapshot tersimpan. Rekening dan mapping sedang diproses.' : 'CoA sedang diambil melalui antrean SAP.' }}
        <a class="control-link" href="{{ request()->fullUrl() }}">Perbarui status</a>
    </p>
@elseif($failed)
    <p class="control-error" role="alert">Proses CoA gagal. {{ $discoveryProgress['reason_code'] ?? $discoveryLatest?->after_data['reason_code'] ?? '' }}</p>
@endif
@if($counts && !$failed)
    <p class="control-caption" role="status">
        {{ $result ? ($result['preview'] ? 'Pratinjau CoA' : 'Hasil pemrosesan snapshot') : 'Hasil sinkronisasi CoA' }}
        · CoA diperiksa {{ $counts['checked'] ?? '—' }}
        · Rekening bank {{ ($result['preview'] ?? false) ? 'akan dibuat' : 'dibuat' }} {{ $counts['bank_created'] ?? '—' }}
        · Kartu kredit {{ ($result['preview'] ?? false) ? 'akan dibuat' : 'dibuat' }} {{ $counts['card_created'] ?? '—' }}
        · Mapping {{ ($result['preview'] ?? false) ? 'akan ditambahkan' : 'ditambahkan' }} {{ ($counts['mapped'] ?? 0) + ($counts['created'] ?? 0) }}
        · Sudah tersedia {{ $counts['existing'] ?? 0 }} · Perlu dilengkapi {{ $counts['review'] ?? 0 }}
        · Dilewati {{ $counts['skipped'] ?? 0 }} · Gagal {{ $counts['failed'] ?? 0 }}
        @if($result && ($counts['review'] ?? 0) > 0)
            <button type="button" class="control-button" data-control-dialog="coa-discovery-review">Lihat kandidat</button>
        @endif
    </p>
    @if(!$result && $summarySource && ($counts['review'] ?? 0) > 0)
        <form method="post" action="{{ route('master.discovery') }}">
            @csrf
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="_source_revision" value="{{ $sourceRevision }}">
            <input type="hidden" name="source_id" value="{{ $summarySource }}">
            @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <button type="submit" class="control-button" name="operation" value="preview">Pratinjau kandidat</button>
        </form>
    @endif
@endif

<dialog id="coa-discovery" class="control-dialog" aria-labelledby="coa-discovery-title">
    <h2 id="coa-discovery-title">Sinkronisasi dari CoA</h2>
    <form method="post" action="{{ route('master.discovery') }}" data-coa-source-form>
        @csrf
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="_source_revision" value="{{ $sourceRevision }}">
        @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label>Sumber SAP
            <select name="source_id" required>
                <option value="">Pilih sumber SAP</option>
                @foreach($discoverySources as $source)
                    @php($canRefresh = in_array($source->company_id, $discoverySyncCompanyIds, true) && $source->last_test_at && $source->has_credentials)
                    <option value="{{ $source->id }}" data-coa-can-refresh="{{ $canRefresh ? '1' : '0' }}" @selected((string) $summarySource === (string) $source->id)>{{ $companies->firstWhere('id', $source->company_id)?->company_code }} · {{ $source->company_db }} · {{ $source->environment }}{{ $canRefresh ? '' : ' · hanya snapshot' }}</option>
                @endforeach
            </select>
        </label>
        <p class="control-caption">Ambil CoA terbaru dari SAP atau proses snapshot CoA yang sudah terbit. Rekening dan mapping yang memenuhi syarat tersimpan otomatis.</p>
        <div class="control-actions">
            <button class="control-button control-primary" type="submit" name="operation" value="refresh" data-coa-refresh>Ambil CoA terbaru</button>
            <button class="control-button" type="submit" name="operation" value="apply">Proses snapshot</button>
            <button class="control-button" type="submit" name="operation" value="preview">Pratinjau snapshot</button>
            <button class="control-button" type="button" data-control-close>Tutup</button>
        </div>
    </form>
</dialog>

@if($result && ($counts['review'] ?? 0) > 0)
    <dialog id="coa-discovery-review" class="control-dialog" aria-labelledby="coa-discovery-review-title">
        <h2 id="coa-discovery-review-title">Kandidat yang perlu dilengkapi</h2>
        <div class="control-scroll"><table>
            <thead><tr><th>Jenis</th><th>Bank</th><th>GL SAP</th><th>Identitas</th><th>Alasan</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($result['review'] as $candidateIndex => $candidate)
                @php($candidateTab = $candidate['kind'] === 'card' ? 'Kartu Kredit' : 'Rekening Bank')
                <tr>
                    <td>{{ $candidateTab }}</td><td>{{ $candidate['bank_code'] ?? '—' }}</td><td><x-ui.gl-account :code="$candidate['coa_code'] ?? null" :source-id="$candidate['source_id'] ?? $summarySource" /></td>
                    <td>{{ $candidate['last_four'] ? '••••'.$candidate['last_four'] : '—' }} {{ $candidate['currency'] }}</td>
                    <td>{{ $messages[$candidate['reason']] }}</td>
                    <td>
                        @if(in_array($candidate['reason'], ['unproven_identity', 'unproven_currency'], true))
                            <a class="control-link" href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => $candidateTab, 'candidate' => $candidateIndex]) }}#{{ $candidate['kind'] === 'card' ? 'master-form' : 'bank-account-create' }}">Lengkapi manual</a>
                        @elseif(in_array($candidate['reason'], ['unknown_bank', 'ambiguous_bank'], true))
                            <a class="control-link" href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => 'Bank']) }}">Periksa Master Bank</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">Tidak ada kandidat yang dapat ditampilkan pada halaman ini.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <form class="control-actions" method="post" action="{{ route('master.discovery') }}">
            @csrf
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="_source_revision" value="{{ $sourceRevision }}">
            <input type="hidden" name="source_id" value="{{ $result['source_id'] }}">
            <input type="hidden" name="operation" value="preview">
            @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($result['page'] > 1)<button type="submit" class="control-button" name="review_page" value="{{ $result['page'] - 1 }}">Sebelumnya</button>@endif
            @if($result['page'] * 25 < $counts['review'])<button type="submit" class="control-button" name="review_page" value="{{ $result['page'] + 1 }}">Berikutnya</button>@endif
            <button type="button" class="control-button" data-control-close>Tutup</button>
        </form>
    </dialog>
@endif
