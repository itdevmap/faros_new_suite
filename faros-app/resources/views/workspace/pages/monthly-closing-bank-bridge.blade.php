<section class="closing-bank-bridge" aria-labelledby="closing-bank-bridge-title">
    <h3 id="closing-bank-bridge-title">Pembentuk selisih saldo</h3>
    <p class="closing-caption">{{ $dateLabel($closingInput['period_start']) }} – {{ $dateLabel($closingInput['cutoff']) }} · {{ $closingInput['currency'] }}</p>
    @foreach($closingPaper['banks'] as $bank)
        <details class="closing-bank-bridge-account" @if($loop->first) open @endif>
            <summary>{{ $bank['label'] }}</summary>
            <div class="control-scroll" tabindex="0" role="region" aria-label="Pembentuk selisih {{ $bank['label'] }}">
                <table data-closing-balance-bridge>
                    <thead><tr>
                        <th scope="col">Komponen</th><th scope="col" class="closing-number">Bank</th>
                        <th scope="col" class="closing-number">SAP GL</th><th scope="col" class="closing-number">Pengaruh ke selisih</th>
                    </tr></thead>
                    <tbody>
                        @foreach($bank['bridge'] as $key => $component)
                            <tr @class(['closing-bridge-total' => $key === 'closing'])>
                                <th scope="row">{{ $component['label'] }}</th>
                                <td class="closing-number faros-amount">{{ $fmt($component['bank']) }}</td>
                                <td class="closing-number faros-amount">{{ $fmt($component['gl']) }}</td>
                                <td class="closing-number faros-amount">{{ $fmt($component['effect']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @foreach($bank['bridge_notes'] as $note)<p class="closing-caption">{{ $note }}</p>@endforeach
        </details>
    @endforeach
    <p class="closing-caption">Selisih saldo akhir = selisih saldo awal + pengaruh mutasi masuk + pengaruh mutasi keluar. Pengaruh mutasi keluar dihitung dari nominal keluar SAP GL dikurangi bank. Mutasi neto sudah mencakup kedua arus.</p>
</section>
