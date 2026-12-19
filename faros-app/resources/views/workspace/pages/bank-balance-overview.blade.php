@if($bankBalanceOverview ?? null)
    @php($bo = $bankBalanceOverview)
    <x-ui.card title="Saldo perusahaan" icon="bank" id="bank-gl-company" data-bank-balance-overview>
        <p class="control-caption">{{ $bo['company']['company_code'] }} · {{ $bo['date'] }} · SAP #{{ $bo['source_id'] }}</p>
        <div class="bank-gl-card-scroll" role="region" aria-label="Saldo perusahaan per mata uang" tabindex="0" data-gl-scroll="company">
            @forelse($bo['groups'] as $group)
                @php($money = fn ($value) => $value === null ? 'Belum tersedia' : app(\App\Support\OperationalDashboard::class)->money($value, $group['currency']))
                <section class="bank-gl-card-section" data-balance-currency="{{ $group['currency'] }}">
                    <h3>{{ $group['currency'] }} · {{ $group['account_count'] }} rekening</h3>
                    @if(in_array(true, array_column($group['rows'], 'pending'), true))
                        <p class="control-caption" role="status">Bukti saldo GL sedang disiapkan. <a href="{{ request()->fullUrl() }}">Periksa kembali</a></p>
                    @endif
                    <dl class="bank-gl-company-totals">
                        <div>
                            <dt>{{ $group['bank_total'] === null ? 'Saldo rekening tersedia' : 'Total saldo rekening' }}</dt>
                            <dd><strong data-balance-total="bank"><span class="faros-amount">{{ $money($group['bank_total'] ?? $group['bank_subtotal']) }}</span></strong></dd>
                        </div>
                        <div>
                            <dt>{{ $group['gl_total'] === null ? 'Saldo GL tersedia' : 'Total saldo GL terkait' }}</dt>
                            <dd><strong data-balance-total="gl"><span class="faros-amount">{{ $money($group['gl_total'] ?? $group['gl_subtotal']) }}</span></strong></dd>
                        </div>
                        <div>
                            <dt>{{ $group['difference'] === null ? 'Selisih rekening tersedia' : 'Selisih' }}</dt>
                            <dd><strong data-balance-total="difference"><span class="faros-amount">{{ $money($group['difference'] ?? $group['paired_difference'] ?? null) }}</span></strong></dd>
                        </div>
                    </dl>
                    <p class="control-caption">
                        {{ $group['bank_known'] }}/{{ $group['account_count'] }} rekening terbukti · {{ $group['gl_known'] }}/{{ $group['coa_count'] }} COA terbukti
                        @if($group['unmapped']) · {{ $group['unmapped'] }} belum terpetakan @endif
                    </p>
                    @if($group['bank_total'] === null && $group['bank_subtotal'] !== null)
                        <p class="control-caption">Sebagian saldo · {{ $group['account_count'] - $group['bank_known'] }} rekening belum tersedia</p>
                    @endif
                    @if($group['gl_total'] === null && $group['gl_subtotal'] === null)
                        <p class="control-caption">Belum ada saldo GL yang terbukti.</p>
                    @endif
                    @if($group['difference'] === null && ($group['paired_count'] ?? 0) > 0)
                        <p class="control-caption">{{ $group['paired_count'] }} / {{ $group['account_count'] }} rekening memiliki kedua saldo.</p>
                    @endif
                    <div class="control-scroll" tabindex="0" role="region" aria-label="Rincian rekening {{ $group['currency'] }}">
                        <table class="bank-gl-compact-table" data-table-scroll>
                            <thead><tr><th>Rekening / COA</th><th>Bank</th><th>SAP GL</th><th>Selisih</th></tr></thead>
                            <tbody>
                                @foreach($group['rows'] as $row)
                                    <tr data-balance-account="{{ $row['id'] }}" data-balance-statement="{{ $row['statement_id'] ?? '' }}">
                                        <th scope="row">{{ $row['bank'] }} · ••••{{ $row['last_six'] }}<small>{{ $row['coa'] ?: 'Belum dipetakan' }}</small></th>
                                        <td><span class="faros-amount">{{ $money($row['bank_balance']) }}</span><small>{{ $row['bank_status'] }}</small></td>
                                        <td><span class="faros-amount">{{ $row['gl_balance'] === null ? 'Belum terbukti' : $money($row['gl_balance']) }}</span><small>{{ $row['gl_status'] }}</small></td>
                                        <td><span class="faros-amount">{{ $row['shared_coa'] ? 'COA bersama' : ($row['difference'] === null ? 'Belum terbukti' : $money($row['difference'])) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <p class="ops-empty">Belum ada rekening aktif pada perusahaan dan sumber ini.</p>
            @endforelse
            @if($bo['groups'])
                <p class="control-caption">Cut-off snapshot {{ $bo['snapshot_cutoff'] }}. COA bersama dihitung satu kali.</p>
            @endif
        </div>
    </x-ui.card>
@endif
