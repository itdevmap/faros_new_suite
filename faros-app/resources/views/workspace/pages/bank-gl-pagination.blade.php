<nav class="bank-gl-pagination" aria-label="Halaman {{ $glabel ?? 'hasil' }}">
    <span>@isset($glabel){{ $glabel }} · @endisset Halaman {{ $gp['page'] }} / {{ $gp['last'] }}</span>
    @if($gp['page'] > 1)
        <a class="control-button" data-premium-nav href="{{ route('workspace.show', array_replace($gbase, [$gparam=>$gp['page'] - 1])) }}">Sebelumnya</a>
    @endif
    @if($gp['page'] < $gp['last'])
        <a class="control-button" data-premium-nav href="{{ route('workspace.show', array_replace($gbase, [$gparam=>$gp['page'] + 1])) }}">Berikutnya</a>
    @endif
</nav>
