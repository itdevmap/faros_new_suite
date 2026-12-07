@props(['title', 'icon', 'subtitle' => null])
<section {{ $attributes->class(['v3-card']) }}><header class="v3-card-heading"><h2><span class="v3-heading-icon"><x-ui.icon :name="$icon"/></span>{{ $title }}@if($subtitle)<small>{{ $subtitle }}</small>@endif</h2>@isset($action){{ $action }}@endisset</header>{{ $slot }}</section>
