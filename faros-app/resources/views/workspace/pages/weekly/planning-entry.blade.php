<section class="wcw-panel" id="weekly-inline-planning" data-weekly-planning-entry data-weekly-inline-planning aria-labelledby="weekly-planning-entry-title">
<h2 id="weekly-planning-entry-title">Perencanaan AR &amp; AP</h2>
<p>Rencana penerimaan AR dan pembayaran AP disusun langsung di bawah ini dalam satu draft rekening. Invoice mengikuti perusahaan, sumber SAP, mata uang, dan hak akses rekening yang dipilih.</p>
@if($accounts->isNotEmpty())
<form method="get" action="{{ route('workspace.show',['module'=>'working-capital']) }}" class="wcw-filters" data-weekly-planning-form>
<input type="hidden" name="tab" value="Budget Mingguan"><input type="hidden" name="mode" value="operational">
<input type="hidden" name="company" value="{{ $selection }}"><input type="hidden" name="environment" value="{{ $environment }}"><input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="cutoff" value="{{ $cutoff }}"><input type="hidden" name="week_start" value="{{ $week }}">
@if($selection==='custom')@foreach($selected as $member)<input type="hidden" name="company_ids[]" value="{{ $member }}">@endforeach @endif
<label>Perusahaan / rekening rencana<select name="bank_account_id" required aria-label="Rekening perencanaan AR dan AP"><option value="">Pilih rekening untuk perencanaan</option>@foreach($accounts as $bank)<option value="{{ $bank->id }}" @selected($inlineAccountSelected&&$account?->id===$bank->id)>{{ $companies->firstWhere('id',$bank->company_id)?->company_code }} · {{ $bank->bank_code }} · •{{ $bank->last_six }} · {{ $bank->currency_code }}</option>@endforeach</select></label>
<button type="submit" class="control-button">Gunakan Rekening</button>
</form>
@else
<p class="control-feedback">Belum ada rekening yang dapat dipakai untuk perencanaan dalam filter dan hak akses saat ini.</p>
@endif
</section>
@if($inlineAccountSelected)
@include('workspace.pages.weekly.editor',['inlinePlanning'=>true])
@if($case)@include('workspace.pages.weekly.workflow')@endif
@else
@foreach(['ar'=>'Rencana AR: Penerimaan','ap'=>'Rencana AP: Pembayaran'] as $kind=>$label)
<section class="wcw-panel" data-weekly-inline-empty="{{ $kind }}"><h2>{{ $label }}</h2><p>Pilih rekening rencana di atas untuk menampilkan invoice sesuai perusahaan, sumber, dan mata uang.</p></section>
@endforeach
@endif
