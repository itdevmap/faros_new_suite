@props(['title', 'icon' => null, 'dot' => false, 'subtitle' => null])
<section {{ $attributes->class(['v3-card']) }}>
    <header class="v3-card-heading">
        <h2>@if($dot)<span class="dashboard-dot" aria-hidden="true"></span>
            @elseif($icon)<span class="v3-heading-icon"><x-ui.icon :name="$icon"/></span>@endif
            {{ $title }}@if($subtitle)<small>{{ $subtitle }}</small>@endif
        </h2>
        @isset($action){{ $action }}@endisset
    </header>
    {{ $slot }}
</section>
