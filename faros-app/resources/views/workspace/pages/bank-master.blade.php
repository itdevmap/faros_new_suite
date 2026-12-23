<section data-canonical-page="bank-master">
    @php
        $listUrl = route('workspace.show', ['module' => 'master-data', 'tab' => 'Rekening Bank']);
        $canAdd = $manage && $activeBanks->isNotEmpty() && $companies->isNotEmpty();
    @endphp
    <x-ui.card title="Rekening Bank" icon="bank">
        <x-slot:action>
            @if($discoverySources->isNotEmpty())
                <button type="button" class="control-button" data-control-dialog="coa-discovery">Sinkronisasi CoA</button>
            @endif
            @if($canAdd)
                <a class="control-button control-primary" href="{{ $edit ? $listUrl : '' }}#bank-account-create">Tambah Rekening</a>
            @elseif($manage)
                <button type="button" class="control-button" disabled aria-describedby="bank-account-prerequisites">Tambah Rekening</button>
            @endif
        </x-slot:action>
        @if($discoverySources->isNotEmpty())
            @include('workspace.pages.coa-discovery')
        @elseif($discoveryCanManage)
            <p class="control-caption">Tidak ada sumber SAP aktif yang tersedia pada lingkup ini.</p>
        @endif
        @if($manage && ! $canAdd)
            <div class="control-actions" id="bank-account-prerequisites">
                @if($activeBanks->isEmpty())
                    <span class="control-caption">Tambahkan atau aktifkan bank sebelum mendaftarkan rekening.</span>
                    <a class="control-link" href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => 'Bank']) }}{{ $manageBank ? '#master-form' : '' }}">{{ $manageBank ? 'Kelola Bank' : 'Lihat Bank' }}</a>
                @endif
                @if($companies->isEmpty())
                    <span class="control-caption">Pilih atau daftarkan perusahaan aktif.</span>
                    <a class="control-link" href="{{ route('workspace.show', ['module' => 'administration', 'tab' => 'Company Access']) }}">Buka Company Access</a>
                @endif
            </div>
        @elseif(! $manage)
            <p class="control-caption">Akses lihat saja. Pengelolaan rekening memerlukan izin administrasi perusahaan.</p>
        @endif
        <form method="get" class="control-filter" action="{{ route('workspace.show', ['module' => 'master-data']) }}">
            <input type="hidden" name="tab" value="Rekening Bank">
            <label>Cari rekening<input name="q" value="{{ $filter['q'] ?? '' }}" maxlength="120" placeholder="Bank atau 4 digit terakhir"></label>
            <label>Bank<select name="bank_id"><option value="">Semua bank</option>
                @foreach($banks as $bank)<option value="{{ $bank->id }}" @selected(($filter['bank_id'] ?? '') == $bank->id)>{{ $bank->name }}</option>@endforeach
            </select></label>
            <label>Status<select name="status"><option value="">Semua status</option>
                <option value="active" @selected(($filter['status'] ?? '') === 'active')>Aktif</option>
                <option value="inactive" @selected(($filter['status'] ?? '') === 'inactive')>Nonaktif</option>
            </select></label>
            <button class="control-button" type="submit">Cari</button>
        </form>
        <div class="control-scroll"><table>
            <thead><tr><th>Perusahaan</th><th>Bank / Rekening</th><th>Mata Uang</th><th>GL SAP</th><th>Sumber</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($accountPage as $account)
                <tr id="master-account-{{ $account->id }}">
                    <td>{{ $companies->firstWhere('id', $account->company_id)?->company_code }}</td>
                    <td>{{ $account->bank?->name ?? $account->bank_code }} ·
                        @if($showAccountId === $account->id && $revealedAccountNumber !== null && $revealedAccountNumber !== '')
                            <strong>{{ $revealedAccountNumber }}</strong>
                        @else
                            ••••{{ $account->last_four }}
                        @endif
                        @if($manage)
                            <small>
                                @if($showAccountId === $account->id)
                                    @if($revealedAccountNumber === null || $revealedAccountNumber === '')
                                        <span>Nomor lengkap tidak tersedia.</span>
                                    @endif
                                    <a class="control-link" href="{{ request()->fullUrlWithQuery(['tab' => 'Rekening Bank', 'show_account' => null]) }}#master-account-{{ $account->id }}">Sembunyikan nomor</a>
                                @else
                                    <a class="control-link" href="{{ request()->fullUrlWithQuery(['tab' => 'Rekening Bank', 'show_account' => $account->id]) }}#master-account-{{ $account->id }}">Lihat nomor lengkap</a>
                                @endif
                            </small>
                        @endif
                        @unless($account->bank)<small>Belum ditautkan ke Master Bank</small>@endunless
                    </td>
                    <td>{{ $account->currency_code }}</td><td><x-ui.gl-account :code="$account->gl_account" :source-id="$account->sap_data_source_id" />
                        @if(isset($coaDisplayCodes[$account->id]) && $coaDisplayCodes[$account->id] !== $account->gl_account)
                            <small>{{ $coaDisplayCodes[$account->id] }}</small>
                        @endif
                    </td>
                    <td>{{ $account->discovered_from_sap ? 'SAP Auto' : 'Manual' }}</td>
                    <td><span class="control-pill {{ $account->is_active ? 'yes' : '' }}">{{ $account->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td>@if($manage)<div class="control-actions">
                        <a class="control-button" href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => 'Rekening Bank', 'edit' => $account->id]) }}#bank-account-edit">Edit Rekening</a>
                        <form method="post" action="{{ route('intake.account.active', $account->id) }}" data-pending-form>
                            @csrf<input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
                            <input type="hidden" name="from_master_data" value="1">
                            <input type="hidden" name="is_active" value="{{ $account->is_active ? 0 : 1 }}">
                            <input type="hidden" name="expected_active" value="{{ $account->is_active ? 1 : 0 }}">
                            <button type="submit" class="control-button">{{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </form>
                    </div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="ops-empty">Belum ada rekening bank terdaftar.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $accountPage->links() }}
    </x-ui.card>
    @if($edit)
        <x-ui.card title="Edit Rekening" icon="bank" id="bank-account-edit">
            <p class="control-caption">
                {{ $companies->firstWhere('id', $edit->company_id)?->company_code }} · {{ $edit->bank?->name ?? $edit->bank_code }} ·
                ••••{{ $edit->last_four }} · {{ $edit->currency_code }} · {{ $edit->environment }}
            </p>
            <form method="post" action="{{ route('master.rekening.link', $edit->id) }}" class="control-form" data-pending-form>
                @csrf
                <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
                <input type="hidden" name="expected_bank_id" value="{{ $edit->bank_id }}">
                <label>Master Bank<select name="bank_id" required @disabled($activeBanks->isEmpty())>
                    <option value="">Pilih bank aktif</option>
                    @foreach($activeBanks as $bank)
                        <option value="{{ $bank->id }}" @selected(old('bank_id', $edit->bank_id) == $bank->id)>{{ $bank->code }} · {{ $bank->name }}</option>
                    @endforeach
                </select></label>
                <button type="submit" class="control-button control-primary" @disabled($activeBanks->isEmpty())>Simpan Pemetaan Bank</button>
                <a class="control-link" href="{{ $listUrl }}">Batal</a>
            </form>
            <p class="control-caption">Nomor rekening, perusahaan, mata uang, dan pemetaan GL SAP dipertahankan saat tautan Master Bank diubah.</p>
        </x-ui.card>
    @elseif($canAdd)
        <x-ui.card title="Tambah Rekening" icon="bank" id="bank-account-create">
            @include('workspace.operations.bank-account-form')
        </x-ui.card>
    @endif
</section>
