@php
$drawerCompanies=[];
foreach($selected as $companyId){
 $banks=[];foreach($accounts->where('company_id',$companyId) as $bank){$banks[]=['id'=>$bank->id,'company_id'=>$bank->company_id,'bank'=>$bank->bank_code,'account'=>$bank->last_six,'currency'=>$currency,'cutoff'=>$cutoff,'balance'=>$positions[$bank->id]['balance'],'cash_balance'=>$positions[$bank->id]['cash_balance'],'kmk_used'=>$positions[$bank->id]['kmk_used'],'liquidity_type'=>$positions[$bank->id]['liquidity_type'],'candidate'=>$positions[$bank->id]['candidate']??null,'date'=>$positions[$bank->id]['date'],'status'=>$positions[$bank->id]['status'],'reason'=>$positions[$bank->id]['reason'],'statement_id'=>$positions[$bank->id]['statement_id'],'gl_balance'=>$positions[$bank->id]['gl_balance']??null,'difference'=>$positions[$bank->id]['difference']??null,'gl_status'=>$positions[$bank->id]['gl_status']??'Bukti GL belum tersedia','url'=>route('workspace.show',array_replace($query,['bank_account_id'=>$bank->id,'drawer'=>'edit'])),'bank_url'=>route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','bank_account_id'=>$bank->id,'environment'=>$environment,'cutoff'=>$cutoff])];}
 $drawerCompanies[$companyId]=$dailyCompanies[$companyId]+['name'=>$companies->firstWhere('id',$companyId)?->company_code??(string)$companyId,'banks'=>$banks];
}
$drawerAll=$dailyTotal+['name'=>'Semua Perusahaan','banks'=>array_merge(...array_column($drawerCompanies,'banks'))];
$catalogRequested=(bool)$inlineAccountSelected;
@endphp
<script type="application/json" data-budget-data>{!! json_encode(['companies'=>$drawerCompanies,'all'=>$drawerAll,'accounts'=>$dailyAccounts,'week'=>$week,'currency'=>$currency,'focus_company'=>$account?->company_id,'focus_bank'=>$account?->id,'catalog_requested'=>$catalogRequested,'module'=>$invoiceModule,'categories'=>['ap'=>'Hutang Vendor (AP)']+config('weekly_workspace.categories')+config('weekly_workspace.receipt_categories')],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) !!}</script>
<aside class="wcw-detail-drawer" data-budget-drawer hidden role="dialog" aria-modal="false" aria-labelledby="weekly-drawer-title" tabindex="-1">
<header><h2 id="weekly-drawer-title">Detail Budget Mingguan</h2><button type="button" class="wcw-eye" data-budget-close aria-label="Tutup detail">×</button></header>
<nav class="wcw-drawer-tabs" aria-label="Detail budget"><button type="button" data-budget-pane="receipt">Penerimaan</button><button type="button" data-budget-pane="payment">Pengeluaran</button></nav>
<div data-budget-detail-content></div>
<section data-budget-edit-panel hidden>
<p class="control-feedback">Editor rekening {{ $account?->bank_code }} •{{ $account?->last_six }}. Pilihan invoice, tanggal, nominal parsial, biaya non-AP, dan minimum cash tersimpan dalam satu rencana rekening.</p>
<div class="wcw-toolbar"><a class="control-button" data-premium-nav href="{{ route('workspace.show',array_replace($query,['bank_account_id'=>$account?->id,'invoice_module'=>'ar','drawer'=>'edit'])) }}">Penerimaan</a><a class="control-button" data-premium-nav href="{{ route('workspace.show',array_replace($query,['bank_account_id'=>$account?->id,'invoice_module'=>'ap','drawer'=>'edit'])) }}">Pengeluaran</a></div>
<p>Rencana AR dan AP tersedia langsung di atas tabel perusahaan.</p><a class="control-button" href="#weekly-inline-planning">Ke panel perencanaan</a>
</section>
<footer><p>Rencana, approval, dan realisasi adalah status terpisah. Dokumen SAP hanya dibaca.</p><button class="control-button" type="button" data-budget-edit>Susun / Ubah Rencana Rekening</button><a class="control-button" data-premium-nav data-budget-actual href="{{ $tabUrl('Budget vs Actual') }}">Verifikasi Actual / Riwayat Approved</a></footer>
</aside>
