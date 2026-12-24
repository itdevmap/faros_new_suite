@php
$globalService = app(\App\Services\GlobalSourceContext::class);
$globalOptions = $globalService->options(auth()->user());
if ($dashboard2??false) {
    $eligibleDashboardCompanies=app(\App\Services\Reporting\BankBalanceConsolidation::class)->allowed(auth()->user());
    $globalOptions['companies']=$globalOptions['companies']->whereIn('id',$eligibleDashboardCompanies);
    $globalOptions['sources']=$globalOptions['sources']->whereIn('company_id',$eligibleDashboardCompanies);
}
$globalContext = request()->attributes->get('faros.context');
$globalChoice = !$globalContext ? ($isReal ? 'faros:'.(app()->environment('production')?'Production':'Testing') : 'preview') : ($globalContext['mode']==='preview' ? 'preview' : ($globalContext['source_id'] ? 'sap:'.$globalContext['source_id'] : 'faros:'.$globalContext['environment']));
if (!$globalContext && session('faros.context_invalid')) $globalChoice = '';
@endphp
<form method="post" action="{{ route('context.update') }}" class="v3-global-source" data-global-source data-source-revision="{{ $globalContext['revision'] ?? '' }}" data-source-company="{{ $globalContext['company_id'] ?? '' }}" data-source-id="{{ $globalContext['source_id'] ?? '' }}" data-source-environment="{{ $globalContext['environment'] ?? '' }}" data-source-mode="{{ $globalContext['mode'] ?? '' }}">
    @csrf
    <input type="hidden" name="return_page" value="{{ request()->routeIs('closing.*')?'closing':(request()->routeIs('dashboard.bank-consolidation')?'dashboard-bank':(request()->routeIs('dashboard')?'dashboard':(request()->routeIs('workspace.show')?'workspace':(request()->routeIs('reports.index')?'reports':'context')))) }}">
    @if(request()->route('module'))<input type="hidden" name="return_module" value="{{ request()->route('module') }}">@endif
    @if(is_string(request('tab')))<input type="hidden" name="return_tab" value="{{ request('tab') }}">@endif
    <label class="v3-context-select"><x-ui.icon name="bank" :size="18"/><span>Perusahaan</span><select name="context_company_id" aria-label="Perusahaan global"><option value="">{{ ($dashboard2??false)?'Semua ('.$globalOptions['companies']->count().' perusahaan)':'Semua yang diizinkan' }}</option>@foreach($globalOptions['companies'] as $company)<option value="{{ $company->id }}" @selected(($globalContext['company_id']??null)===$company->id)>{{ $company->company_code }}</option>@endforeach</select></label>
    <label class="v3-context-select"><x-ui.icon name="database" :size="18"/><span>{{ ($arEnhanced??false)?'Database':'Sumber' }}</span><select name="source_choice" aria-label="Sumber global" data-v3-source required>
        @if($globalChoice==='')<option value="" selected>Pilih ulang sumber global</option>@endif
        @if(app()->environment(['local','testing']))<option value="preview" @selected($globalChoice==='preview')>Fixture lokal (SIMULASI)</option>@endif
        @if($globalOptions['companies']->isNotEmpty())<option value="faros:Testing" @selected($globalChoice==='faros:Testing')>{{ ($dashboard2??false)?'Bank (Saldo & Rekonsiliasi) · Testing':'FAROS · Testing · semua sumber' }}</option><option value="faros:Production" @selected($globalChoice==='faros:Production')>{{ ($dashboard2??false)?'Bank (Saldo & Rekonsiliasi) · Production':'FAROS · Production · semua sumber' }}</option>@endif
        @foreach($globalOptions['sources'] as $source)<option value="sap:{{ $source->id }}" data-company="{{ $source->company_id }}" @selected($globalChoice==='sap:'.$source->id)>SAP {{ $source->company_db }} · {{ $source->environment }}</option>@endforeach
    </select></label>
    <button class="v3-global-apply" type="submit" data-pending-label="Menerapkan…">{{ ($dashboard2??false)?'Tampilan Global':'Terapkan Global' }}</button>
</form>
