<section class="sap-source-band" aria-label="Sumber SAP terpilih">
    <div class="sap-source-summary">
        <span class="sap-source-icon"><x-ui.icon name="database" :size="27"/></span>
        <div>
            @if($selected)<span class="sap-source-company">{{ $companies->firstWhere('id', $selected->company_id)?->company_code ?? 'Sumber SAP' }}</span>@endif
            <h2>{{ $selected?->company_db ?? 'Belum ada sumber terdaftar' }}</h2>
            @if($selected)
                <div class="sap-source-tags">
                    <span>{{ $selected->environment }} · v{{ $selected->version }}</span>
                    <span class="sap-source-status" data-ready="{{ $connectionReady ? 'true' : 'false' }}" title="{{ $connectionReady ? 'Koneksi sumber terpilih berhasil diuji' : $connectionStatus }}">{{ $connectionStatus }}</span>
                </div>
            @endif
        </div>
    </div>
    @if($sources->isNotEmpty())
        <form method="get" class="sap-source-picker">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label>Sumber terdaftar
                <select name="source_id">
                    @foreach($sources as $source)
                        <option value="{{ $source->id }}" @selected($selected?->id === $source->id)>{{ $source->company_db }} · {{ $source->environment }} · #{{ $source->id }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="control-button">Pilih Sumber</button>
        </form>
    @endif
</section>
@if($selected?->environment === 'Production' && !$environmentEnabled)
    <p class="sap-note" role="status"><x-ui.icon name="info" :size="16"/>Koneksi dan sinkronisasi Production belum diaktifkan.</p>
@endif
