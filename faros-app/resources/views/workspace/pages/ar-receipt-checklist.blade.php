<x-ui.card title="Checklist Rencana Penerimaan AR" icon="users">
<p class="ops-note">Centang invoice yang diproyeksikan akan ditagih dan dibayar pelanggan minggu depan, lalu submit pengajuan.</p>
@if($arPlan)
<section data-ar-checklist data-currency="{{ $arPlan['currency'] }}">
<div class="ar-plan-scope"><div><strong>Minggu penerimaan {{ $arPlan['week_start'] }} — {{ $arPlan['week_end'] }}</strong><small>Rekening tujuan {{ $arPlan['account']->bank_code }} · ••••{{ $arPlan['account']->last_six }} · {{ $arPlan['currency'] }}</small></div><span class="control-pill">Outstanding pada snapshot</span></div>
<p class="control-caption">Sumber AR cut-off {{ $arPlan['source_cutoff'] }} · pengambilan {{ \Carbon\CarbonImmutable::parse($arPlan['captured_at'],'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB. Saldo outstanding mengikuti bukti saat pengambilan; tanggal jatuh tempo bukan janji pembayaran. Pilihan tidak dibatasi hanya invoice yang jatuh tempo minggu depan.</p>
<form method="get" action="{{ route('workspace.show','working-capital') }}" class="control-filter ar-plan-search" data-ar-search>
@foreach(request()->except('ar_search','ar_page','ar_selected','ar_history_page') as $key=>$value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
@foreach($input['company_ids'] as $companyId)<input type="hidden" name="company_ids[]" value="{{ $companyId }}">@endforeach
<input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="Rencana AR"><input type="hidden" name="bank_account_id" value="{{ $arPlan['account']->id }}">
<label>Cari nomor invoice atau pelanggan<input name="ar_search" value="{{ $arPlan['search'] }}" maxlength="100" placeholder="Nomor invoice / kode / nama pelanggan"></label><div data-ar-search-selection></div><button type="submit" class="control-button">Cari</button>
</form>
<form method="post" action="{{ route('capital.ar-plan') }}" data-pending-form data-ar-submit>
@csrf
<input type="hidden" name="bank_account_id" value="{{ $arPlan['account']->id }}"><input type="hidden" name="week_start" value="{{ $arPlan['week_start'] }}"><input type="hidden" name="run_id" value="{{ $arPlan['run_id'] }}"><input type="hidden" name="base_id" value="{{ $arPlan['latest_id'] }}"><input type="hidden" name="request_key" value="{{ $freshKey() }}">
<div class="control-scroll ar-plan-invoices" tabindex="0" role="region" aria-label="Daftar invoice AR yang dapat dipilih"><table class="ar-plan-table"><thead><tr><th><input type="checkbox" data-ar-all aria-label="Pilih semua invoice pada halaman ini" @disabled(!$arPlan['can_submit'])></th><th>Invoice</th><th>Pelanggan</th><th>Jatuh tempo</th><th>Outstanding / proyeksi ({{ $arPlan['currency'] }})</th></tr></thead><tbody>
@forelse($arPlan['items'] as $item)
<tr><td><input type="checkbox" data-ar-invoice name="selected[]" value="{{ $item['result_id'] }}" data-amount="{{ $item['amount'] }}" @checked(in_array($item['result_id'],array_column($arPlan['selected'],'result_id'),true)) @disabled(!$arPlan['can_submit']) aria-label="Pilih invoice {{ $item['doc_num'] }}"></td><td><strong>{{ $item['doc_num'] }}</strong><small>DocEntry {{ $item['invoice_key'] }}</small></td><td>{{ $item['customer'] }}<small>{{ $item['customer_code'] }}</small></td><td>{{ $item['due_date']??'Belum terverifikasi' }}</td><td><span class="faros-amount">{{ $fmt($item['amount']) }}</span></td></tr>
@empty<tr><td colspan="5" class="ops-empty">Tidak ada invoice outstanding positif yang sesuai filter. Invoice lunas, dibatalkan, dan saldo belum terverifikasi tidak dapat dipilih.</td></tr>@endforelse
</tbody></table></div>
<div data-ar-pagination>{{ $arPlan['rows']->links() }}</div>
<div data-ar-hidden-selection></div>
<div class="ar-plan-summary" role="status" aria-live="polite"><strong><span data-ar-count>{{ count($arPlan['selected']) }}</span> invoice dipilih</strong><span>Total proyeksi {{ $arPlan['currency'] }} <strong data-ar-total><span class="faros-amount">{{ $fmt(\App\Support\Decimal::sum(array_column($arPlan['selected'],'amount'))) }}</span></strong></span><button type="button" class="control-button" data-ar-clear>Kosongkan pilihan</button></div>
<p class="control-error" data-ar-limit role="alert" hidden>Maksimal 100 invoice per pengajuan. Kurangi pilihan sebelum submit.</p>
<label class="ar-plan-note">Catatan pengajuan (opsional)<textarea name="note" maxlength="500" rows="2" placeholder="Contoh: target penagihan dan konfirmasi pelanggan">{{ old('note') }}</textarea></label>
<button type="submit" class="control-button control-primary" data-ar-submit-button data-pending-label="Memeriksa outstanding dan menyimpan pengajuan…" @disabled(!$arPlan['can_submit'])>Submit Rencana AR</button>
@unless($arPlan['can_submit'])<p class="control-caption">Diperlukan hak perencanaan dan submit Working Capital untuk mengajukan pilihan.</p>@endunless
<p class="control-caption">Nominal proyeksi memakai seluruh outstanding invoice terpilih. Pilihan tetap tersimpan saat mencari atau berpindah halaman dalam daftar ini. Setiap submit membuat revisi lengkap rekening/minggu; versi sebelumnya tetap disimpan.</p>
</form>
<p class="ops-note">Status diajukan adalah rencana penagihan. Budget Mingguan dan Forecast tetap memakai rencana approved; pengajuan checklist belum menambah kas atau melunasi invoice.</p>
<h3 class="cash-subheading" data-ar-history>Riwayat pengajuan Rencana AR</h3>
<div class="control-scroll"><table><thead><tr><th>Pengajuan</th><th>Minggu penerimaan</th><th>Invoice / total</th><th>Status</th><th>Rincian pilihan</th></tr></thead><tbody>
@forelse($arPlan['history'] as $proposal)@php($proposalData=$proposal->payload['data'])
<tr><td>Revisi {{ $proposal->revision }}<small>{{ $proposal->created_at }} UTC · #{{ substr($proposal->id,0,8) }}</small></td><td>{{ $proposal->week_start }} — {{ \Carbon\CarbonImmutable::parse($proposal->week_start)->addDays(6)->toDateString() }}</td><td>{{ count($proposalData['selections']) }} invoice<small><span class="faros-amount">{{ $arPlan['currency'] }} {{ $fmt($proposalData['amount']) }}</span></small></td><td><span class="control-pill">Diajukan{{ $proposal->id===$arPlan['latest_id']?' · terkini':'' }}</span></td><td><details><summary>Lihat invoice</summary>@foreach($proposalData['selections'] as $chosen)<p>#{{ $chosen['doc_num'] }} · {{ $chosen['customer'] }} · <span class="faros-amount">{{ $fmt($chosen['amount']) }}</span></p>@endforeach @if($proposalData['note'])<p>{{ $proposalData['note'] }}</p>@endif</details></td></tr>
@empty<tr><td colspan="5" class="ops-empty">Belum ada pengajuan checklist untuk rekening ini.</td></tr>@endforelse
</tbody></table></div>{{ $arPlan['history']->links() }}
<script type="application/json" data-ar-selection>{!! json_encode($arPlan['selected'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
</section>
@else
<p class="control-feedback {{ $arPlanError?'control-error':'' }}" role="status">{{ $arPlanError??'Pilih perusahaan dan rekening tujuan penerimaan pada filter untuk membuka daftar AR.' }}</p>
@if($arPlanError)<a class="control-button" data-premium-nav href="{{ request()->fullUrlWithQuery(['ar_selected'=>null,'ar_page'=>null]) }}">Muat ulang daftar tanpa pilihan lama</a>@endif
@endif
</x-ui.card>
