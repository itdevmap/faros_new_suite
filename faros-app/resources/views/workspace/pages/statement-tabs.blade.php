@php
    $inbox = $definition['tabs'][0];
    $activeTab = in_array($tab, $definition['inbox_tools'], true) ? $inbox : $tab;
    $scope = array_filter(['module' => 'statements', 'mode' => $operational ? 'operational' : 'preview',
        'environment' => $operational ? ($environment ?? null) : null]);
@endphp
<nav class="control-tabs ops-tabs statements-workspace-tabs" aria-label="Dokumen Bank">
    @foreach($definition['tabs'] as $name)
        <a data-premium-nav href="{{ route('workspace.show', $scope + ['tab' => $name]) }}"
            @if($activeTab === $name) aria-current="page" @endif>
            <x-ui.workspace-tab-icon :name="$name"/>
            <span>{{ $definition['tab_labels'][$name] ?? $name }}</span>
        </a>
    @endforeach
</nav>
