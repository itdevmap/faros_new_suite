<aside id="v3-sidebar" class="v3-sidebar" aria-label="Navigasi utama" data-geometry="sidebar">
    <a class="v3-brand" href="{{ route('dashboard',$isOperational?['mode'=>'operational']:[]) }}" data-premium-nav aria-label="FAROS Dashboard"><svg class="v3-brand-symbol" width="34" height="52" viewBox="0 0 52 72" aria-hidden="true"><path d="m20 19-9 47 29-7-7-40Z" fill="#a4ebbd"/><path d="m16 42 20-16 2 10-24 18Z" fill="#09663f"/><path d="M16 13h20v9H16z" fill="#d8f4c4"/><path d="m12 13 14-10 14 10Z" fill="#7cca93"/><path d="M26 3V0M7 69l40-11" stroke="#d1f5d6" stroke-width="2"/></svg><span><strong>FAROS<sup>®</sup></strong><small>Finance Reconciliation &amp;<br>Working Capital Suite</small></span></a>
    <nav id="v3-primary-nav" aria-label="Menu FAROS">
        @php($hiddenItems = config('faros.sidebar_hidden', []))
        @foreach($navigationGroups as $key => $group)
            @php($sidebarLinks = array_filter($group['links'], fn ($link) => !in_array($link['key'], $hiddenItems, true)))
            @continue(!$sidebarLinks)
            <div class="v3-nav-group" data-nav-group="{{ $key }}" role="group" aria-labelledby="nav-group-{{ $key }}">
                <span class="v3-nav-section" id="nav-group-{{ $key }}">{{ $group['label'] }}</span>
                @foreach($sidebarLinks as $link)
                    <a class="v3-nav{{ $link['active'] ? ' active' : '' }}" href="{{ $link['url'] }}" data-nav-item="{{ $link['key'] }}" data-premium-nav title="{{ $link['label'] }}" aria-label="{{ $link['label'] }}" @if($link['active']) aria-current="page" @endif>
                        <x-ui.icon :name="$link['icon']" :size="20"/><span>{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
        @unless(in_array('reference', $hiddenItems, true))
            <a class="v3-nav v3-reference-link" href="#v3-reference-info" data-v3-reference-toggle title="Gambar Referensi"><x-ui.icon name="picture" :size="20"/><span>Gambar Referensi</span></a>
        @endunless
    </nav>
</aside>
