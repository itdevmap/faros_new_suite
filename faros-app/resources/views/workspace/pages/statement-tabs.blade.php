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
@if($activeTab === $inbox && $definition['inbox_tools'])
    <nav class="statement-inbox-tools" aria-label="Alat Inbox Masuk">
        @foreach([$inbox, ...$definition['inbox_tools']] as $tool)
            @php($target = $scope + ['tab' => $tool])
            @if($tool === 'Upload Manual' && count($definition['tabs']) === 1)
                @php($target['document_type'] = 'credit_card_statement')
            @endif
            <a class="control-button" data-premium-nav href="{{ route('workspace.show', $target) }}"
                @if($tab === $tool) aria-current="page" @endif>
                <x-ui.workspace-tab-icon :name="$tool"/>
                <span>{{ $tool === $inbox ? 'Dokumen Masuk' : $tool }}</span>
            </a>
        @endforeach
    </nav>
@endif
