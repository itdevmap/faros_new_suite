@if(app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.companies'))
<details class="wcw-panel"><summary>Klasifikasi rekening untuk kas operasional / fasilitas KMK</summary>
<p>Gunakan hanya berdasarkan penetapan Finance. Klasifikasi ini memisahkan tampilan kas dan pemakaian pinjaman; tidak mengubah rekening koran, saldo GL, atau snapshot approved. Seluruh perubahan dicatat pada audit.</p>
@foreach($accounts as $bank)
<form method="post" action="{{ route('capital.accounts.liquidity',$bank->id) }}" class="wcw-toolbar" data-pending-form>
@include('workspace.pages.v2.source-fields')<input type="hidden" name="environment" value="{{ $bank->environment }}"><input type="hidden" name="company_id" value="{{ $bank->company_id }}"><input type="hidden" name="sap_data_source_id" value="{{ $bank->sap_data_source_id }}"><input type="hidden" name="liquidity_version" value="{{ $bank->liquidity_version??1 }}">
<strong>{{ $companies->firstWhere('id',$bank->company_id)?->company_code }} · {{ $bank->bank_code }} •{{ $bank->last_six }}</strong>
<label>Jenis rekening<select name="liquidity_type"><option value="operating" @selected(($bank->liquidity_type??'operating')==='operating')>Kas operasional</option><option value="kmk" @selected($bank->liquidity_type==='kmk')>Fasilitas pinjaman KMK</option></select></label>
<label>Dasar / alasan Finance<input name="reason" minlength="10" maxlength="500" value="{{ $bank->liquidity_reference }}" required></label><button class="control-button">Simpan klasifikasi</button>
</form>
@endforeach</details>
@endif
