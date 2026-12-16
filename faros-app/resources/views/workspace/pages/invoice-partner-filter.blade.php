<div class="ar-partner-filter" data-ar-partner-filter>
    <label for="ar-partner-select">{{ $label }}</label>
    <div class="ar-partner-field">
        <select id="ar-partner-select" name="card_hash">
            <option value="">Semua {{ $label }}</option>
            @foreach($options as $option)
                <option value="{{ $option['hash'] }}" @selected(($f['card_hash'] ?? '') === $option['hash'])>{{ $option['name'] }}</option>
            @endforeach
        </select>
        <input id="ar-partner-search" type="search" role="combobox" aria-autocomplete="list"
            aria-expanded="false" aria-controls="ar-partner-suggestions" autocomplete="off" spellcheck="false"
            placeholder="Cari nama {{ mb_strtolower($label) }}…" hidden>
        <div class="ar-partner-dropdown" data-ar-partner-dropdown hidden>
            <ul id="ar-partner-suggestions" role="listbox" aria-label="Saran {{ $label }}"></ul>
            <p data-ar-partner-empty hidden>Nama {{ mb_strtolower($label) }} tidak ditemukan.</p>
        </div>
        <span class="ar-sr-only" data-ar-partner-status role="status"></span>
    </div>
</div>
