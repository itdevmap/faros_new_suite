@php
    $closingInput = $closing['parameters'];
    $closingCompany = $closingInput['company_ids'][0];
    $closingPrevious = $closing['previous'];
    $closingPaper = $page['paper'];
    $closingQuery = \Illuminate\Support\Arr::except($closingInput, ['ar_control', 'ap_control', 'source_id']);
    $closingModuleUrl = fn ($module, $extra = []) => route('workspace.show', array_replace([
        'module' => $module, 'company_id' => $closingCompany, 'environment' => $closingInput['environment'],
        'currency' => $closingInput['currency'], 'cutoff' => $closingInput['cutoff'],
        'period_start' => $closingInput['period_start'], 'period_end' => $closingInput['cutoff'],
        'date_from' => $closingInput['period_start'], 'date_to' => $closingInput['cutoff'],
    ], $extra));
@endphp
<section class="v3-kpis visual-kpis closing-kpis" aria-label="Ringkasan pemeriksaan" data-monthly-closing>
    <x-ui.kpi-card title="Pemeriksaan Lengkap" :value="$page['passed'].' / '.$page['total']" icon="clipboard" :note="$page['pending'].' pemeriksaan perlu dilengkapi'" badge="Bulanan"/>
    <x-ui.kpi-card title="Rekening Lengkap" :value="$page['banks_complete'].' / '.count($closingPaper['banks'])" icon="bank" note="Rekening koran sesuai periode" badge="Bank"/>
    <x-ui.kpi-card title="Analisis Piutang" :value="$page['documents']['ar']['available'].' / '.$page['documents']['ar']['total']" icon="users" note="Hasil analisis sumber tersedia" badge="AR"/>
    <x-ui.kpi-card title="Analisis Utang" :value="$page['documents']['ap']['available'].' / '.$page['documents']['ap']['total']" icon="coins" note="Hasil analisis sumber tersedia" badge="AP"/>
</section>
<div class="closing-main-grid">
    <x-ui.card title="Pemeriksaan Periode" icon="clipboard" class="closing-check-panel">
        <x-slot:action><span class="closing-context-label">{{ $page['company'] }} · {{ $page['month'] }}</span></x-slot:action>
        <div class="control-scroll closing-check-table" data-closing-checks>
            <table><thead><tr><th>Pemeriksaan</th><th>Status</th><th>Hasil &amp; tindak lanjut</th></tr></thead><tbody>
                @foreach($closing['checks'] as $check)
                    <tr><td>{{ $check['label'] }}</td>
                        <td><span class="closing-result {{ $check['passed'] ? 'is-complete' : 'is-pending' }}">{{ $check['passed'] ? 'Lengkap' : 'Belum lengkap' }}</span></td>
                        <td><p>{{ $check['detail'] }}</p>
                            @if(in_array($check['module'], ['bank', 'ar', 'ap']))
                                <button type="button" class="control-link" data-control-dialog="{{ $check['module'] === 'bank' ? 'closing-bank-details' : 'closing-document-details' }}" aria-haspopup="dialog">{{ $check['module'] === 'bank' ? 'Rincian rekening' : 'Rincian '.strtoupper($check['module']) }} →</button>
                            @endif
                        </td></tr>
                @endforeach
            </tbody></table>
        </div>
    </x-ui.card>
    <x-ui.card title="Status Closing" icon="check-circle" class="closing-decision">
        <span class="closing-result closing-state {{ $page['closed'] || $page['state'] === 'Siap ditutup' ? 'is-complete' : 'is-pending' }}">{{ $page['state'] }}</span>
        <p class="closing-decision-description">{{ $page['description'] }}</p>
        <dl class="closing-metadata"><div><dt>Perusahaan</dt><dd>{{ $page['company'] }}</dd></div><div><dt>Periode</dt><dd>{{ $page['month'] }}</dd></div>
            <div><dt>Bukti sampai</dt><dd>{{ $dateLabel($closingInput['cutoff']) }}</dd></div><div><dt>Mata uang</dt><dd>{{ $closingInput['currency'] }}</dd></div>
            @if(!empty($closing['checked_at']))<div><dt>Diperiksa</dt><dd>{{ \Carbon\CarbonImmutable::parse($closing['checked_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd></div>@endif
        </dl>
        @if(!$report && (!empty($closing['can_capture']) || ($closing['can_close'] && !$closing['unchanged'])))
            <form method="post" action="{{ $closing['can_close'] ? route('management.closing') : route('management.closing.capture') }}" class="closing-decision-form" data-pending-form>
                @csrf
                @foreach($closingInput as $key => $value)
                    @if(is_array($value))@foreach($value as $member)<input type="hidden" name="{{ $key }}[]" value="{{ $member }}">@endforeach
                    @else<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <input type="hidden" name="fingerprint" value="{{ $closing['fingerprint'] }}">
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <label for="closing-notes">Catatan pemeriksaan<textarea id="closing-notes" name="notes" rows="3" maxlength="1000" placeholder="Catat tindak lanjut atau hasil pemeriksaan...">{{ old('notes') }}</textarea></label>
                <div class="closing-decision-actions">
                    @if(!empty($closing['can_capture']))<button type="submit" formaction="{{ route('management.closing.capture') }}" class="control-button" data-pending-label="Menyimpan...">Simpan Pemeriksaan</button>@endif
                    @if($closing['can_close'] && !$closing['unchanged'])<button type="submit" class="control-button control-primary" @disabled(!$closing['ready']) data-pending-label="Menutup periode...">Tutup Periode</button>@endif
                </div>
            </form>
        @endif
        @if(!$report && !$closing['can_close'])<p class="closing-caption">Penutupan periode memerlukan persetujuan penanggung jawab berwenang.</p>@endif
        @if($closingPrevious)
            <div class="closing-record"><strong>{{ ($closingPrevious['closing']['record_type'] ?? 'closed') === 'closed' ? 'Catatan penutupan' : 'Catatan pemeriksaan' }}</strong>
                <span>{{ $closingPrevious['closing']['actor_name'] }} · {{ \Carbon\CarbonImmutable::parse($closingPrevious['captured_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</span>
                <p>{{ $closingPrevious['closing']['notes'] ?: 'Tidak ada catatan tambahan.' }}</p>
                @unless($report)<a class="control-link" data-premium-nav href="{{ route('management.show', ['report' => $closing['previous_id'], 'tab' => 'Closing Readiness']) }}">Buka catatan tersimpan →</a>@endunless
                @if(!empty($closingPrevious['closing']['previous_id']))<a class="control-link" data-premium-nav href="{{ route('management.show', ['report' => $closingPrevious['closing']['previous_id'], 'tab' => 'Closing Readiness']) }}">Catatan sebelumnya →</a>@endif
            </div>
        @endif
    </x-ui.card>
</div>
<x-ui.card title="Selisih Saldo Bank dan SAP GL" icon="bank" class="closing-bank-balances">
    <x-slot:action><span class="closing-context-label">{{ $dateLabel($closingInput['cutoff']) }} · {{ $closingInput['currency'] }}</span></x-slot:action>
    <dl class="closing-balance-totals">
        <div><dt>Rekening bisa dibandingkan</dt><dd>{{ $page['balances']['comparable'] }} / {{ count($closingPaper['banks']) }}</dd></div>
        <div><dt>Rekening berselisih</dt><dd>{{ $page['balances']['comparable'] ? $page['balances']['with_difference'] : 'Belum tersedia' }}</dd></div>
        <div><dt>Selisih neto terverifikasi</dt><dd class="faros-amount">{{ $fmt($page['balances']['net']) }}</dd></div>
        <div><dt>Jumlah selisih absolut</dt><dd class="faros-amount">{{ $fmt($page['balances']['absolute']) }}</dd></div>
    </dl>
    <div class="control-scroll" tabindex="0" role="region" aria-label="Rincian selisih saldo per rekening">
        <table data-closing-bank-balances><thead><tr>
            <th scope="col">Rekening / GL</th><th scope="col" class="closing-number">Saldo bank</th>
            <th scope="col" class="closing-number">Saldo SAP GL</th><th scope="col" class="closing-number">Selisih bank − GL</th><th scope="col">Hasil</th>
        </tr></thead><tbody>
            @forelse($closingPaper['banks'] as $bank)
                @php($balance = $bank['balance'])
                <tr>
                    <td>{{ $bank['label'] }}<small>{{ $bank['gl_account'] ?? 'GL belum dipetakan' }}</small></td>
                    <td class="closing-number faros-amount">{{ $fmt($balance['bank']) }}</td>
                    <td class="closing-number faros-amount">{{ $fmt($balance['gl']) }}</td>
                    <td class="closing-number faros-amount">{{ $fmt($balance['difference']) }}</td>
                    <td>
                        <span class="closing-result {{ $balance['status'] === 'Seimbang' ? 'is-complete' : 'is-pending' }}">{{ $balance['status'] }}</span>
                        @foreach(array_filter([$balance['bank_note'], $balance['gl_note']]) as $note)<small>{{ $note }}</small>@endforeach
                        @if(!$report && !empty($bank['source_id']))
                            <a class="control-link closing-balance-link" data-premium-nav href="{{ $closingModuleUrl('bank', [
                                'tab' => 'Bank-to-GL', 'account_id' => $bank['account_id'],
                                'snapshot_id' => $balance['snapshot_id'], 'statement_snapshot_id' => $balance['statement_id'],
                            ]) }}">Telusuri Bank-to-GL</a>
                        @endif
                    </td>
                </tr>
            @empty<tr><td colspan="5">Belum ada rekening aktif pada mata uang ini.</td></tr>@endforelse
        </tbody></table>
    </div>
    <p class="closing-caption">Total memakai rekening yang bisa dibandingkan. Jumlah absolut menjumlahkan besar selisih setiap rekening.</p>
    @if($closingPaper['banks'])
        @include('workspace.pages.monthly-closing-bank-bridge')
    @endif
</x-ui.card>
<x-ui.card title="Ringkasan Bukti Piutang & Utang" icon="database" class="closing-portfolio">
    <x-slot:action><button type="button" class="control-link" data-control-dialog="closing-document-details" aria-haspopup="dialog">Rincian sumber →</button></x-slot:action>
    <div class="control-scroll"><table><thead><tr><th>Modul</th><th>Cakupan analisis</th><th>Outstanding ({{ $closingInput['currency'] }})</th><th>Keterangan</th></tr></thead><tbody>
        @foreach(['ar' => 'Piutang (AR)', 'ap' => 'Utang (AP)'] as $module => $label)
            <tr><td>{{ $label }}</td><td>{{ $page['documents'][$module]['available'] }} / {{ $page['documents'][$module]['total'] }} sumber tersedia</td>
                <td class="faros-amount closing-number">{{ $fmt($page['documents'][$module]['outstanding']) }}</td>
                <td>{{ $page['documents'][$module]['outstanding'] === null ? 'Saldo belum lengkap pada cut-off.' : 'Saldo invoice sumber terverifikasi; invoice Open dapat diteruskan.' }}</td></tr>
        @endforeach
    </tbody></table></div>
</x-ui.card>
<footer class="closing-workspace-footer"><span>{{ $page['reference'] }} · {{ $page['scope'] }}</span>
    @if(!empty($closing['history']))<button type="button" class="control-link" data-control-dialog="closing-history" aria-haspopup="dialog">Riwayat pemeriksaan ({{ count($closing['history']) }}) →</button>@else<span>Belum ada riwayat pada periode ini</span>@endif
</footer>
@include('workspace.pages.monthly-closing-details')
