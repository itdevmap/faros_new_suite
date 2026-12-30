@php
    $tabContext = \Illuminate\Support\Arr::only($periodFilters, ['period_start', 'period_end'])
        + request()->only('company_id', 'source_id');
@endphp
<nav class="control-tabs ops-tabs" aria-label="Rekonsiliasi AR/AP - Bank">
    @foreach(config('faros.modules.ar-ap-bank.tabs') as $name)
        <a data-premium-nav href="{{ route('workspace.show', ['module' => 'ar-ap-bank', 'tab' => $name] + $tabContext) }}"
            @if($tab === $name) aria-current="page" @endif>
            <x-ui.workspace-tab-icon :name="$name"/>
            <span>{{ $name }}</span>
        </a>
    @endforeach
</nav>
