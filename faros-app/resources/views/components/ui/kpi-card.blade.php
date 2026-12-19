@props(['title', 'value', 'icon' => null, 'dot' => false, 'tone' => 'green', 'note', 'badge' => 'FAROS', 'amount' => false])
<article {{ $attributes->class(['v3-kpi']) }}>
    @if($dot)<span class="dashboard-dot dashboard-dot-{{ $tone }}" aria-hidden="true"></span>
    @elseif($icon)<span class="v3-icon-tile v3-icon-{{ $tone }}"><x-ui.icon :name="$icon" :size="31"/></span>@endif
    <div class="v3-kpi-copy"><h2>{{ $title }}</h2><strong @class(['faros-amount' => $amount || preg_match('/^(?:Rp|[A-Z]{3})\h+[-−]?\d/u', (string) $value)])>{{ $value }}</strong><p>{{ $note }}</p></div>
    <x-ui.status-badge :tone="$tone">{{ $badge }}</x-ui.status-badge>
</article>
