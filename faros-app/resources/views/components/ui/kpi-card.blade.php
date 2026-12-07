@props(['title', 'value', 'icon', 'tone' => 'green', 'note', 'badge' => 'Simulasi'])
<article {{ $attributes->class(['v3-kpi']) }}><span class="v3-icon-tile v3-icon-{{ $tone }}"><x-ui.icon :name="$icon" :size="31"/></span><div class="v3-kpi-copy"><h2>{{ $title }}</h2><strong>{{ $value }}</strong><p>{{ $note }}</p></div><x-ui.status-badge :tone="$tone">{{ $badge }}</x-ui.status-badge></article>
