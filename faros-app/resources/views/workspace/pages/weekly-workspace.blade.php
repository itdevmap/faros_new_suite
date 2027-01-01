@extends('layouts.dashboard-v3')
@section('title','Working Capital — Perencanaan Kas Mingguan')
@section('content')
@php
$money=fn($v)=>app(\App\Support\OperationalDashboard::class)->money($v,$currency,2);
$end=\Carbon\CarbonImmutable::parse($week)->addDays(6)->toDateString();
$focus=$account?($forecasts[$account->id]??null):null;
$query=['module'=>'working-capital','mode'=>'operational','environment'=>$environment,'currency'=>$currency,'company'=>$selection,'company_ids'=>$selection==='custom'?$selected:null,'bank_account_id'=>$f['bank_account_id']??null,'cutoff'=>$cutoff,'week_start'=>$week];
$tabUrl=fn($name)=>route('workspace.show',$query+['tab'=>$name]);
@endphp
<link rel="stylesheet" href="{{ asset('css/weekly-workspace.css') }}?v={{ filemtime(public_path('css/weekly-workspace.css')) }}">
<div class="wcw" data-weekly-workspace data-categories="{{ json_encode(config('weekly_workspace.categories')) }}" data-canonical-page="working-capital" data-week="{{ $week }}" data-currency="{{ $currency }}">
<section class="v3-page-header ops-heading"><button type="button" class="v3-icon-button" data-v3-sidebar-toggle aria-label="Buka atau ciutkan navigasi" aria-expanded="true"><x-ui.icon name="menu"/></button><span class="v3-page-symbol"><x-ui.icon name="chart" :size="34"/></span><div><h1>Working Capital & Budget Mingguan</h1><p>Budget, rencana, realisasi dan funding dalam satu ruang kerja.</p><span class="control-data-label">@if(app()->environment('testing'))TESTING TERISOLASI · FIXTURE QA, BUKAN SAP LIVE · @endif DATA OPERASIONAL FAROS · {{ $environment }} · {{ $currency }} · Sumber lokal tersinkron; bukan posting SAP @isset($preparedAt) &middot; Diperiksa {{ \Carbon\CarbonImmutable::createFromTimestamp($preparedAt)->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB @endisset</span></div><img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true"><a class="v3-refresh" href="{{ request()->fullUrl() }}" aria-label="Muat ulang"><x-ui.icon name="sync"/></a></section>
@include('workspace.pages.weekly.budget-kpis')
@include('workspace.pages.weekly.liquidity-summary')
<nav class="control-tabs ops-tabs" aria-label="Working Capital">@foreach($definition['tabs'] as $name)<a href="{{ $tabUrl($name) }}" data-premium-nav @if($name===$tab) aria-current="page" @endif><x-ui.workspace-tab-icon :name="$name"/><span>{{ $name }}</span></a>@endforeach</nav>
@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="control-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@foreach(array_unique($warnings) as $warning)<p class="control-feedback" role="status">{{ $warning }}</p>@endforeach
<div class="wcw-feedback" data-weekly-feedback role="status" aria-live="polite"></div>
<form method="get" class="wcw-filters"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="environment" value="{{ $environment }}">
<label>Perusahaan<select name="company">@if($selection==='custom')<option value="custom" selected>Pilihan perusahaan ({{ count($selected) }})</option>@endif<option value="all">Semua perusahaan yang diizinkan ({{ $companies->count() }})</option>@foreach($companies as $company)<option value="{{ $company->id }}" @selected((string)$company->id===$selection)>{{ $company->company_code }} — {{ $company->company_name }}</option>@endforeach</select></label>
@if($selection==='custom')@foreach($selected as $member)<input type="hidden" name="company_ids[]" value="{{ $member }}">@endforeach @endif<label>Rekening fokus (editor)<select name="bank_account_id"><option value="">Semua rekening dalam scope</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string)($f['bank_account_id']??'')===(string)$a->id)>{{ $companies->firstWhere('id',$a->company_id)?->company_code }} · {{ $a->bank_code }} •{{ $a->last_six }} · {{ $a->currency_code }}</option>@endforeach</select></label>
<label>Tanggal cut-off<input type="date" name="cutoff" value="{{ $cutoff }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label><label>Minggu rencana (Senin)<input type="date" name="week_start" value="{{ $week }}" required></label><label>Currency<input name="currency" value="{{ $currency }}" pattern="[A-Z]{3}" maxlength="3" size="3" required></label><button class="control-button control-primary">Terapkan</button></form>
@if($tab!=='Budget Mingguan')<p class="control-caption">{{ count($selected) }} perusahaan · {{ $accounts->count() }} rekening · W+1 {{ $week }} — {{ $end }} · {{ $totals['valid'] }} saldo dokumen bank valid. Saldo kandidat lama dan rencana belum approved bukan dana yang sudah diterima. Untuk penyimpanan lintas sumber, pilih Semua Sumber pada toolbar global.</p>@endif
@if($tab==='Saldo Cut-off')@include('workspace.pages.weekly.cutoff')
@elseif($tab==='Budget Mingguan')
@include('workspace.pages.weekly.budget-overview')
<p class="control-caption">{{ count($selected) }} perusahaan · {{ $accounts->count() }} rekening · W+1 {{ $week }} — {{ $end }} · {{ $totals['valid'] }} saldo dokumen bank valid. Saldo kandidat lama dan rencana belum approved bukan dana yang sudah diterima. Untuk penyimpanan lintas sumber, pilih Semua Sumber pada toolbar global.</p>
@include('workspace.pages.weekly.budget-drawer')
@elseif($tab==='Funding Holding')@include('workspace.pages.weekly.funding')
@elseif($tab==='Budget vs Actual')@include('workspace.pages.weekly.actual')
@endif
@if($case&&$tab!=='Budget Mingguan')@include('workspace.pages.weekly.workflow')@endif
<p class="control-caption">Sumber dan approval diperiksa kembali pada setiap aksi. Validasi bank, rencana kas, approval FAROS, realisasi transaksi dan rekonsiliasi SAP adalah status yang berbeda.</p>
</div>
@endsection
