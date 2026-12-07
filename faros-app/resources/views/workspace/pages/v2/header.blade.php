<section class="v3-page-header ops-heading"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="bank" :size="34"/></button><div><h1>{{ ($dashboardWorkspace ?? false) ? 'Financial Command Center' : 'Rekonsiliasi Bank' }}</h1><p>Prioritas kerja, bukti sumber, dan keputusan yang dapat ditelusuri.</p><span class="control-data-label">Data FAROS · {{ $environment }} · {{ $start }} — {{ $end ?? $cutoff }}</span></div><img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true"></section>
@if($dashboardWorkspace ?? false)
<nav class="control-tabs" aria-label="Dashboard"><a aria-current="page" href="{{ route('dashboard',['mode'=>'operational']) }}">Monitoring Rekonsiliasi</a><a data-premium-nav href="{{ route('dashboard',['mode'=>'operational','monitoring'=>0]) }}">Kas & Laporan Keuangan</a></nav>
@else
<nav class="control-tabs ops-tabs" aria-label="Rekonsiliasi Bank">@foreach($definition['tabs'] as $name)<a data-premium-nav href="{{ route('workspace.show',array_filter(['module'=>'bank','mode'=>'operational','tab'=>$name,'environment'=>$environment,'account_id'=>$account?->id ?? ($f['account_id'] ?? null)])) }}" @if($tab===$name) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav>
@endif
@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if(session('control_error'))<p class="control-feedback error" role="alert">{{ session('control_error') }}</p>@endif
@if($errors->any())<div class="control-feedback error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
