@php
    $canRefresh = $withinContext && $canSync && $selected->last_test_at && $selected->is_active
        && app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment);
    $periodRun = ($storedFilters['stored'] ?? null) === 'history' && ($storedResult['run']->coverage_mode ?? null) === 'period'
        ? $storedResult['run'] : null;
    $groupOptions = config('sap.groups');
    $groupLabels = ['JournalEntries' => 'Jurnal', 'Payments' => 'Pembayaran', 'A/R' => 'Piutang (AR)',
        'A/P' => 'Utang (AP)', 'COA' => 'Daftar akun (CoA)', 'Down Payments' => 'Uang muka', 'Deposits' => 'Setoran'];
    $defaultGroups = $periodRun
        ? array_keys(array_filter($groupOptions, fn ($objects) => !array_diff($objects, $periodRun->object_types)))
        : array_diff(array_keys($groupOptions), ['Down Payments', 'Deposits']);
    $chosenGroups = (array) old('groups', array_filter($storedFilters['stored_groups'] ?? []) ?: $defaultGroups);
    $from = old('period_start', $storedFilters['stored_from'] ?? $periodRun?->requested_start ?? $periodRun?->period_start ?? $globalPeriod['from'] ?? null);
    $to = old('period_end', $storedFilters['stored_to'] ?? $periodRun?->period_end ?? $globalPeriod['to'] ?? null);
    $today = now('Asia/Jakarta')->toDateString();
@endphp

@if($canBrowseStored)
    @include('workspace.pages.sap-cash-flow-master')
@endif

<x-ui.card title="Sinkronisasi periode" icon="sync" id="sap-stored" class="sap-period-card">
    @if($canBrowseStored)
        <x-slot:action><a class="control-link" href="{{ route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $selected->id, 'stored' => 'coa'] + \Illuminate\Support\Arr::only($storedFilters, ['stored_from', 'stored_to', 'stored_groups'])) }}#sap-stored">Lihat CoA tersimpan</a></x-slot:action>
    @endif

    @if($selected)
        <form method="post" action="{{ route('sap.sync', $selected->id) }}" class="sap-sync-form">
            @csrf
            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            @if($appliedSource)<input type="hidden" name="_source_revision" value="{{ $appliedSource['revision'] }}">@endif
            <fieldset class="sap-period-fields" aria-label="Cakupan sinkronisasi" @disabled(!$canBrowseStored && !$canRefresh)>
                <div class="sap-period-grid">
                    <div role="group" aria-labelledby="sap-date-label">
                        <h3 id="sap-date-label"><x-ui.icon name="calendar" :size="17"/>Rentang tanggal</h3>
                        <div class="sap-dates">
                            <label>Dari<input type="date" name="period_start" required max="{{ $today }}" value="{{ is_string($from) ? $from : '' }}"></label>
                            <label>Cut-off<input type="date" name="period_end" required max="{{ $today }}" value="{{ is_string($to) ? $to : '' }}"></label>
                        </div>
                    </div>
                    <div role="group" aria-labelledby="sap-object-label">
                        <h3 id="sap-object-label"><x-ui.icon name="layers" :size="17"/>Kelompok objek</h3>
                        <div class="sap-object-options">
                            @foreach(array_keys($groupOptions) as $group)
                                <label><input type="checkbox" name="groups[]" value="{{ $group }}" @checked(in_array($group, $chosenGroups, true))>{{ $groupLabels[$group] ?? $group }}</label>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="control-actions sap-period-actions">
                    @if($canBrowseStored)<button type="submit" name="period_action" value="stored" class="control-button"><x-ui.icon name="database" :size="17"/>Lihat data tersimpan</button>@endif
                    <button type="submit" name="period_action" value="refresh" class="control-button control-primary" @disabled(!$canRefresh)><x-ui.icon name="sync" :size="17"/>Perbarui dari SAP</button>
                </div>
            </fieldset>
        </form>
        @if(!$withinContext)
            <p class="control-caption" data-sap-global-mismatch>Pilih sumber ini di Sumber Global untuk memakai periode ini.</p>
        @elseif(!$canSync)
            <p class="control-caption">Pembaruan dari SAP memerlukan izin sinkronisasi perusahaan.</p>
        @elseif(!$canRefresh)
            <p class="control-caption">Pembaruan memerlukan sumber aktif dengan uji koneksi berhasil.</p>
        @endif
        <p class="sap-note" data-sap-period-limit><x-ui.icon name="info" :size="16"/><span>Maksimal 366 hari untuk penarikan dari SAP.@if(config('sap.cumulative_period_enabled')) Penarikan kumulatif juga memperbarui dokumen lama dalam cakupannya.@endif</span></p>
        @include('workspace.pages.sap-stored-snapshot')
    @else
        <p class="control-caption">Daftarkan sumber dan uji koneksi untuk menjalankan sync.</p>
    @endif
</x-ui.card>
