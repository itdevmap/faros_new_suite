@php
    $storedUrl = route('workspace.show', ['module' => 'sap']);
@endphp
    @if($storedError)
        <p class="control-feedback error" role="alert">{{ $storedError }}</p>
    @elseif($storedResult)
        @php
            $snapshot = $storedResult['snapshot'];
            $rows = $storedResult['rows'];
            $coa = $storedResult['object'] === 'ChartOfAccounts';
            $captured = \Carbon\CarbonImmutable::parse($snapshot->captured_at, 'UTC')->timezone('Asia/Jakarta');
        @endphp
        <div class="sap-stored-result" data-sap-stored-result>
            <header class="sap-snapshot-heading">
                <span class="sap-stage-icon"><x-ui.icon name="database" :size="20"/></span>
                <div>
                    <h3>{{ $coa ? 'Daftar akun tersimpan' : 'Snapshot tersimpan' }}</h3>
                    <p>{{ $snapshot->period_start }} – {{ $snapshot->period_end }} · {{ substr($snapshot->id, 0, 8) }}</p>
                </div>
                <time datetime="{{ $captured->toIso8601String() }}">Diambil {{ $captured->format('d M Y H:i') }} WIB</time>
            </header>
            @if($storedResult['run']->coverage_mode !== 'period')
                <p class="control-caption">Cakupan publikasi {{ str_replace('_', ' ', $storedResult['run']->coverage_mode) }}.</p>
            @endif
            <form method="get" action="{{ $storedUrl }}#sap-stored" class="control-filter sap-stored-filters">
                <input type="hidden" name="tab" value="Sync Periode">
                <input type="hidden" name="source_id" value="{{ $selected->id }}">
                <input type="hidden" name="stored" value="{{ $storedFilters['stored'] }}">
                <input type="hidden" name="stored_run" value="{{ $storedResult['run']->id }}">
                @foreach(['stored_from', 'stored_to'] as $filter)
                    @if(filled($storedFilters[$filter] ?? null))
                        <input type="hidden" name="{{ $filter }}" value="{{ $storedFilters[$filter] }}">
                    @endif
                @endforeach
                @foreach(array_filter($storedFilters['stored_groups'] ?? []) as $group)
                    <input type="hidden" name="stored_groups[]" value="{{ $group }}">
                @endforeach
                @if($storedFilters['stored'] === 'history')
                    <label>Objek<select name="stored_object">
                        @foreach($storedResult['objects'] as $object)
                            <option value="{{ $object }}" @selected($object === $storedResult['object'])>{{ $object }}</option>
                        @endforeach
                    </select></label>
                @endif
                <label>{{ $coa ? 'Awalan kode akun' : 'Awalan ID SAP' }}<input type="search" name="stored_key" maxlength="128" value="{{ $storedFilters['stored_key'] ?? '' }}"></label>
                <button type="submit" class="control-button">Tampilkan</button>
            </form>
            @if($coa)<p class="control-caption">Metadata akun dari snapshot tersimpan pada waktu penarikan di atas.</p>@endif
            <div class="control-scroll sap-table-shell">
                <table>
                    <thead><tr>
                        <th scope="col">{{ $coa ? 'Kode akun' : 'ID SAP tersimpan' }}</th>
                        @if($coa)<th scope="col">Nama akun</th><th scope="col">Mata uang</th>@else<th scope="col">Tanggal posting</th>@endif
                    </tr></thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr><td>{{ $row['key'] }}</td>
                                @if($coa)
                                    <td>{{ $row['verified'] ? ($row['label'] ?? '—') : 'Bukti akun belum terverifikasi' }}</td>
                                    <td>{{ $row['currency'] ?? '—' }}</td>
                                @else
                                    <td>{{ $row['date'] ?? '—' }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $coa ? 3 : 2 }}" class="sap-empty">Tidak ada data tersimpan untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())<div class="control-pagination">{{ $rows->links() }}</div>@endif
        </div>
    @elseif($storedFilters)
        <div class="sap-empty-state" role="status"><x-ui.icon name="database" :size="25"/><strong>Belum ada snapshot tersimpan yang memenuhi cakupan ini.</strong></div>
    @endif
