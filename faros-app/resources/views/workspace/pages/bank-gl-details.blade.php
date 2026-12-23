<div class="bank-gl-summary-details">
    <div class="bank-gl-summary-table">
        <h3>Saldo awal dan arus kas</h3>
        <table data-gl-balance-bridge>
            <thead><tr><th scope="col">Komponen</th><th scope="col">Bank</th><th scope="col">SAP GL</th><th scope="col">Selisih</th></tr></thead>
            <tbody>
                <tr data-gl-opening-bridge>
                    <th scope="row">Saldo awal</th>
                    <td><span class="faros-amount">{{ $gm($bankOpening) }}</span></td><td><span class="faros-amount">{{ $gm($glOpening) }}</span></td><td data-gl-opening-difference><span class="faros-amount">{{ $gm($openingDifference) }}</span></td>
                </tr>
                @foreach(['in' => 'Masuk', 'out' => 'Keluar'] as $flow => $label)
                    @php($gap = $ga['movement'][$flow.'_difference'])
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        <td><span class="faros-amount">{{ $gm($ga['movement']['bank_'.$flow]) }}</span></td>
                        <td><span class="faros-amount">{{ $gm($ga['movement']['gl_'.$flow]) }}</span></td>
                        <td>
                            @if(\App\Support\Decimal::cmp($gap, '0') !== 0)
                                <a class="control-link faros-amount" href="{{ route('workspace.show', $gbase + ['gl_trace_flow' => $flow]) }}#bank-gl-trace"
                                    aria-label="Lihat baris selisih {{ strtolower($label) }} {{ $gm($gap) }}">{{ $gm($gap) }}</a>
                            @else
                                <span class="faros-amount">{{ $gm($gap) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="bank-gl-summary-table" id="bank-gl-open-rows">
        <h3>Sisa alokasi</h3>
        <table>
            <thead><tr><th scope="col">Sisi</th><th scope="col">Masuk</th><th scope="col">Keluar</th></tr></thead>
            <tbody>
                @foreach(['bank' => 'Bank', 'gl' => 'SAP GL'] as $side => $label)
                    @php($remaining = $ga[$side.'_allocation'])
                    <tr>
                        <th scope="row">{{ $label }}<small data-gl-allocation="{{ $side }}">{{ $remaining['open_count'] }} dari {{ $remaining['total'] }} baris</small></th>
                        <td><span class="faros-amount">{{ $gm($remaining['remaining_in']) }}</span></td><td><span class="faros-amount">{{ $gm($remaining['remaining_out']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="control-caption">Sisa dihitung berdasarkan alokasi final FAROS.</p>
    </div>
</div>
