<nav class="{{ $tabClass ?? 'control-tabs ops-tabs' }} statements-workspace-tabs" aria-label="Dokumen Bank">
    @foreach($tabItems ?? $definition['tabs'] as $name)
        <a data-premium-nav href="{{ route('workspace.show', array_filter(['module' => 'statements', 'tab' => $name, 'mode' => $operational ? 'operational' : 'preview', 'environment' => $operational ? ($environment ?? null) : null])) }}"
            @if($tab === $name) aria-current="page" @endif>
            <x-ui.workspace-tab-icon :name="$name"/>
            <span>{{ $definition['tab_labels'][$name] ?? $name }}</span>
        </a>
    @endforeach
</nav>
