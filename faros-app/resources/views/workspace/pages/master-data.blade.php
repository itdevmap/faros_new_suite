@extends('layouts.dashboard-v3')
@section('title', 'Master Data')
@section('content')
<section class="v3-page-header ops-heading">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="database" :size="34"/></span>
    <div class="v3-heading-copy"><h1>Master Data</h1></div>
</section>
<nav class="control-tabs ops-tabs" aria-label="Master Data">
    @foreach($tabs as $name)
        <a data-premium-nav href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => $name]) }}" @if($tab === $name) aria-current="page" @endif><x-ui.workspace-tab-icon :name="$name"/><span>{{ $name }}</span></a>
    @endforeach
</nav>
@include('workspace.pages.master-feedback')
@if($tab === 'Rekening Bank')
    @include('workspace.pages.bank-master')
@else
    @php($isCard = $tab === 'Kartu Kredit')
    <x-ui.card :title="$tab" :icon="$isCard ? 'statement' : 'bank'">
        <x-slot:action>
            @if($isCard && $discoverySources->isNotEmpty())
                <button type="button" class="control-button" data-control-dialog="coa-discovery">Sinkronisasi CoA</button>
            @endif
            @if($isCard ? $companies->whereIn('id', $cardManageIds)->isNotEmpty() : $manageBank)
                @if($isCard && !$edit)
                    <button type="button" class="control-button control-primary" data-control-dialog="master-form">Tambah Kartu</button>
                @else
                    <a class="control-button control-primary" href="{{ $edit ? route('workspace.show', ['module'=>'master-data', 'tab'=>$tab]).'#master-form' : '#master-form' }}">{{ $isCard ? 'Tambah Kartu' : 'Tambah Bank' }}</a>
                @endif
            @endif
        </x-slot:action>
        @if($isCard && $discoverySources->isNotEmpty())
            @include('workspace.pages.coa-discovery')
        @elseif($isCard && $discoveryCanManage)
            <p class="control-caption">Tidak ada sumber SAP aktif yang tersedia pada lingkup ini.</p>
        @endif
        <form method="get" action="{{ route('workspace.show', ['module'=>'master-data']) }}" class="control-form">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label>Cari<input name="q" type="search" maxlength="120" value="{{ $filter['q'] ?? '' }}"></label>
            @if($isCard)
                <label>Bank<select name="bank_id"><option value="">Semua</option>@foreach($banks as $bank)<option value="{{ $bank->id }}" @selected(($filter['bank_id'] ?? null) == $bank->id)>{{ $bank->name }}</option>@endforeach</select></label>
            @endif
            <label>Status<select name="status"><option value="">Semua</option><option value="active" @selected(($filter['status'] ?? '') === 'active')>Aktif</option><option value="inactive" @selected(($filter['status'] ?? '') === 'inactive')>Nonaktif</option></select></label>
            <button class="control-button" type="submit">Terapkan</button>
        </form>
        <div class="control-scroll"><table>
            <thead><tr>
                @if($isCard)<th>Nama Kartu</th><th>Bank</th><th>Nomor Kartu</th><th>Perusahaan</th><th>Mata Uang</th><th>GL SAP</th>
                @else<th>Kode Bank</th><th>Nama Bank</th>@endif
                <th>Status</th><th>Aksi</th>
            </tr></thead>
            <tbody>
            @forelse($records as $record)
                <tr>
                    @if($isCard)
                        <td>{{ $record->name }}<small>{{ $record->discovered_from_sap ? 'SAP Auto' : 'Manual' }}</small></td><td>{{ $record->bank->name }}</td><td>•••• {{ $record->last_four }}</td><td>{{ $record->company->company_code }}</td><td>{{ $record->currency_code }}</td>
                        <td><x-ui.gl-account :code="$record->gl_account" :source-id="$record->sap_data_source_id" />@if(isset($coaDisplayCodes[$record->id]) && $coaDisplayCodes[$record->id] !== $record->gl_account)<small>{{ $coaDisplayCodes[$record->id] }}</small>@endif</td>
                    @else
                        <td>{{ $record->code }}</td><td>{{ $record->name }}</td>
                    @endif
                    <td><span class="control-pill {{ $record->is_active ? 'yes' : '' }}">{{ $record->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td>
                        @if($isCard && in_array($record->company_id, $cardManageIds, true))
                            <a class="control-link" href="{{ route('workspace.show', ['module'=>'master-data', 'tab'=>$tab, 'edit'=>$record->id]) }}#master-form">Edit</a>
                        @elseif(! $isCard && $manageBank)
                        <div class="control-actions">
                            <a class="control-button" href="{{ route('workspace.show', ['module'=>'master-data', 'tab'=>$tab, 'edit'=>$record->id]) }}#master-form">Edit Bank</a>
                            <form method="post" action="{{ route('master.bank.status', $record->id) }}" data-pending-form>
                                @csrf
                                <input type="hidden" name="is_active" value="{{ $record->is_active ? 0 : 1 }}">
                                <input type="hidden" name="expected_active" value="{{ $record->is_active ? 1 : 0 }}">
                                <button type="submit" class="control-button">{{ $record->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $isCard ? 8 : 4 }}" class="ops-empty">Belum ada data yang sesuai.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $records->links() }}
        @if(! $isCard && ! $manageBank)
            <p class="control-caption">Akses lihat saja. Tambah, edit, dan ubah status Bank memerlukan izin kelola Master Bank.</p>
        @elseif($isCard && $companies->whereIn('id', $cardManageIds)->isEmpty())
            <p class="control-caption">Akses lihat saja. Pengelolaan kartu memerlukan izin kelola Master Kartu Kredit pada perusahaan.</p>
        @endif
    </x-ui.card>
    @if($isCard ? $companies->whereIn('id', $cardManageIds)->isNotEmpty() : $manageBank)
        @if($isCard)
            <dialog id="master-form" class="control-dialog" aria-label="{{ $edit ? 'Edit Kartu' : 'Tambah Kartu' }}" @if($edit || $discoveryCandidate || $errors->any()) data-coa-open-card @endif>
        @else
            <section id="master-form">
        @endif
            <x-ui.card :title="($edit ? 'Edit ' : 'Tambah ').($isCard ? 'Kartu' : 'Bank')" :icon="$isCard ? 'statement' : 'bank'">
                @php($useGlLookup = $isCard && $manage && app(\App\Services\AccessControl::class)->allows(auth()->user(), 'sap.connection.manage'))
                @php($candidate = $edit ? null : $discoveryCandidate)
                <form method="post" action="{{ route($isCard ? 'master.card' : 'master.bank', $edit ? [$edit->id] : []) }}" class="control-form" data-pending-form
                    @if($useGlLookup) data-bank-account-form data-gl-optional data-gl-url="{{ route('intake.bank-gl') }}" @endif>
                    @csrf
                    <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
                    @if($isCard)
                        <input type="hidden" name="environment" value="{{ $environment }}">
                        @if($edit)<input type="hidden" name="version" value="{{ $edit->version }}">@endif
                        <label>Nama Kartu<input name="card_name" maxlength="80" required value="{{ $edit?->name }}"></label>
                        <label>Bank<select name="bank_id" required><option value="">Pilih bank</option>@foreach($banks->filter(fn ($bank) => $bank->is_active || $edit?->bank_id === $bank->id) as $bank)<option value="{{ $bank->id }}" @selected(old('bank_id', $edit?->bank_id ?? ($candidate['bank_id'] ?? null)) == $bank->id)>{{ $bank->name }}</option>@endforeach</select></label>
                        <label>Empat Digit Terakhir<input name="last_four" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required value="{{ $edit?->last_four ?? ($candidate['last_four'] ?? null) }}"></label>
                        <label>Perusahaan<select name="company_id" required><option value="">Pilih perusahaan</option>@foreach($companies->whereIn('id', $cardManageIds)->filter(fn ($company) => !$edit || $edit->company_id === $company->id) as $company)<option value="{{ $company->id }}" @selected(old('company_id', $edit?->company_id ?? ($candidate['company_id'] ?? null)) == $company->id)>{{ $company->company_code }}</option>@endforeach</select></label>
                        <label>Mata Uang<input name="currency_code" maxlength="3" pattern="[A-Z]{3}" required value="{{ old('currency_code', $edit?->currency_code ?? ($candidate ? $candidate['currency'] : 'IDR')) }}"></label>
                        <label>Sumber SAP<select name="sap_data_source_id"><option value="">Tanpa pemetaan</option>@foreach($sources as $source)<option value="{{ $source->id }}" data-company="{{ $source->company_id }}" data-environment="{{ $source->environment }}" @selected(old('sap_data_source_id', $edit?->sap_data_source_id ?? $candidate['source_id'] ?? (request()->attributes->get('faros.context')['source_id'] ?? null)) == $source->id)>{{ $source->company_db }}</option>@endforeach</select></label>
                        @if($useGlLookup)
                            <label>Cari GL SAP<input type="search" data-gl-search disabled></label>
                            @php($prefilledGl = $edit?->gl_account ?? $candidate['coa_code'] ?? null)
                            <label>GL SAP (opsional)<select name="gl_account" data-bank-gl aria-describedby="card-gl-status"><option value="">Tanpa GL</option>@if($prefilledGl)<option selected value="{{ $prefilledGl }}">{{ app(\App\Support\GlAccountLabel::class)->label(auth()->user(), $prefilledGl, $edit?->sap_data_source_id ?? $candidate['source_id'] ?? null) }}</option>@endif</select></label>
                            <button class="control-button" type="button" data-gl-reload disabled>Ambil Ulang GL SAP</button>
                            <p id="card-gl-status" data-gl-status role="status">Pilih sumber SAP untuk mencari GL.</p>
                        @elseif($edit?->gl_account)<input type="hidden" name="gl_account" value="{{ $edit->gl_account }}">@endif
                    @else
                        <label>Kode Bank<input name="code" maxlength="32" pattern="[A-Z0-9_-]{2,32}" required value="{{ $bankCodeLocked ? $edit->code : old('code', $edit?->code) }}" @readonly($bankCodeLocked)>
                            @if($bankCodeLocked)<small>Kode sudah dipakai oleh rekening atau kartu.</small>@endif
                        </label>
                        <label>Nama Bank<input name="name" maxlength="120" required value="{{ old('name', $edit?->name) }}"></label>
                    @endif
                    <label>Status<select name="is_active"><option value="1" @selected(old('is_active', $edit?->is_active ?? true))>Aktif</option><option value="0" @selected(!old('is_active', $edit?->is_active ?? true))>Nonaktif</option></select></label>
                    <button class="control-button control-primary" type="submit" @if($useGlLookup) data-bank-save @endif>Simpan</button>
                    @if($isCard && !$edit)<button type="button" class="control-button" data-control-close>Tutup</button>@endif
                    @if($edit)<a class="control-link" href="{{ route('workspace.show', ['module'=>'master-data','tab'=>$tab]) }}">Batal</a>@endif
                </form>
            </x-ui.card>
        @if($isCard)
            </dialog>
        @else
            </section>
        @endif
    @endif
@endif
@endsection
