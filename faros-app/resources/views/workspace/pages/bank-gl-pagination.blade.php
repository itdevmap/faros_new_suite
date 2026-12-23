<nav class="bank-gl-pagination" aria-label="Halaman {{ $glabel ?? 'hasil' }}">
    <span>@isset($glabel){{ $glabel }} · @endisset Halaman {{ $gp['page'] }} / {{ $gp['last'] }}</span>
    @if($gp['page'] > 1)
        <a class="control-button" @unless(isset($ganchor)) data-premium-nav @endunless href="{{ route('workspace.show', array_replace($gbase, [$gparam=>$gp['page'] - 1])) }}{{ $ganchor ?? '' }}">Sebelumnya</a>
    @endif
    @if($gp['page'] < $gp['last'])
        <a class="control-button" @unless(isset($ganchor)) data-premium-nav @endunless href="{{ route('workspace.show', array_replace($gbase, [$gparam=>$gp['page'] + 1])) }}{{ $ganchor ?? '' }}">Berikutnya</a>
    @endif
</nav>
