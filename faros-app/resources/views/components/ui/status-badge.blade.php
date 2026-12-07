@props(['tone' => 'neutral'])
<span {{ $attributes->class(['v3-badge', 'v3-badge-'.$tone]) }}>{{ $slot }}</span>
