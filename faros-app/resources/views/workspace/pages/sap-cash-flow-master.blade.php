<x-ui.card title="Master Cash Flow" icon="layers" id="sap-cash-flow-master">
    @if($canRefresh && !$cashFlowError)
        <x-slot:action>
            <form method="post" action="{{ route('sap.cash-flow-master', $selected->id) }}">
                @csrf
                @if($appliedSource)<input type="hidden" name="_source_revision" value="{{ $appliedSource['revision'] }}">@endif
                <button type="submit" name="intent" value="{{ $cashFlowMaster ? 'refresh' : 'load' }}" class="control-button">
                    <x-ui.icon name="sync" :size="17"/>{{ $cashFlowMaster ? 'Perbarui master' : 'Tarik master' }}
                </button>
            </form>
        </x-slot:action>
    @endif

    @if($cashFlowError)
        <p class="control-feedback error" role="alert">{{ $cashFlowError }}</p>
    @elseif($cashFlowMaster)
        @php
            $masterUrl = fn ($list) => route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $selected->id, 'cash_flow_list' => $list]).'#sap-cash-flow-master';
        @endphp
        <div class="control-actions">
            <a class="control-link" href="{{ $masterUrl('groups') }}" @if($cashFlowList === 'groups') aria-current="true" @endif>{{ count($cashFlowMaster['groups']) }} grup Cash Flow</a>
            <a class="control-link" href="{{ $masterUrl('accounts') }}" @if($cashFlowList === 'accounts') aria-current="true" @endif>{{ count(array_filter($cashFlowMaster['accounts'], fn ($account) => $account['cash'])) }} akun kas/bank dan pemetaan COA</a>
        </div>
        <p class="control-caption">Tersimpan {{ $cashFlowMaster['saved_at']->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB. Perbarui saat master di SAP berubah.</p>
    @else
        <p class="control-caption">Grup dari <code>U_GROUP_CASHFLOW</code> dan pemetaan akun dari Chart of Accounts disimpan per sumber dan dipakai lintas periode.</p>
        @if(!$canRefresh)
            <p class="control-caption">Penarikan awal memerlukan izin sinkronisasi dan koneksi SAP teruji.</p>
        @endif
    @endif

    @if($cashFlowRows)
        <div class="control-scroll sap-table-shell" tabindex="0" aria-label="{{ $cashFlowList === 'groups' ? 'Grup Cash Flow dari SAP' : 'Akun terkait Cash Flow dari SAP' }}">
            @if($cashFlowList === 'groups')
                <table class="control-table">
                    <thead><tr><th scope="col">Kode</th><th scope="col">Jenis</th><th scope="col">Penerimaan</th><th scope="col">Pengeluaran</th></tr></thead>
                    <tbody>
                        @forelse($cashFlowRows as $group)
                            <tr><td>{{ $group['Code'] }}</td><td>{{ ['O' => 'Operasional', 'I' => 'Investasi', 'P' => 'Pendanaan'][$group['U_AA_CF_GROUP'] ?? ''] ?? '—' }}</td><td>{{ $group['U_AA_CF_POSITIF'] ?? '—' }}</td><td>{{ $group['U_AA_CF_NEGATIF'] ?? '—' }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="control-empty">Tidak ada grup pada halaman ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="control-table">
                    <thead><tr><th scope="col">Kode COA</th><th scope="col">Nama akun</th><th scope="col">Kas/bank</th><th scope="col">Grup SAP</th></tr></thead>
                    <tbody>
                        @forelse($cashFlowRows as $account)
                            <tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] ?? 'Nama akun belum tersedia' }}</td><td>{{ $account['cash'] ? 'Ya' : '—' }}</td><td>{{ $account['group'] ?? '—' }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="control-empty">Tidak ada akun terkait Cash Flow pada halaman ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
        @if($cashFlowRows->hasPages())<div class="control-pagination">{{ $cashFlowRows->links() }}</div>@endif
    @endif
</x-ui.card>
