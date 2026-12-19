<section class="v3-page-header ops-heading"><span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="bank" :size="34"/></span><div class="v3-heading-copy"><h1>{{ ($dashboardWorkspace ?? false) ? 'Financial Command Center' : 'Rekonsiliasi Bank' }}</h1><x-ui.workspace-heading-info><p>Prioritas kerja, bukti sumber, dan keputusan yang dapat ditelusuri.</p><span class="control-data-label">Data FAROS · {{ $environment }} · {{ $start }} — {{ $end ?? $cutoff }}</span></x-ui.workspace-heading-info></div></section>

@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if(session('control_error'))<p class="control-feedback error" role="alert">{{ session('control_error') }}</p>@endif
@if($errors->any())<div class="control-feedback error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
