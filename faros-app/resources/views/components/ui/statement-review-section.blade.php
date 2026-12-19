@props(['title', 'icon', 'disclosure' => false, 'open' => false, 'hint' => null])

@if($disclosure)
    <details class="ops-review-section" @if($open) open @endif>
        <summary>{{ $title }} @if($hint) <small>{{ $hint }}</small> @endif</summary>
        <div class="ops-review-section-body">{{ $slot }}</div>
    </details>
@else
    <x-ui.card :title="$title" :icon="$icon">{{ $slot }}</x-ui.card>
@endif
