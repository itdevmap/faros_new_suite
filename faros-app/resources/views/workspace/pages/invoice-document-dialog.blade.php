<dialog class="control-dialog invoice-document-dialog" data-invoice-dialog
    @if(request()->filled('selected') && $selectedData) data-invoice-auto-open @endif
    aria-labelledby="invoice-document-title">
    <header class="ar-card-title">
        <h2 id="invoice-document-title">Detail Dokumen {{ strtoupper($module) }}</h2>
        <button type="button" class="control-button" data-invoice-close autofocus>Tutup</button>
    </header>
    <div data-invoice-body>
        @if(request()->filled('selected'))
            @include('workspace.pages.invoice-document-content')
        @endif
    </div>
</dialog>
@php
    $modalDocuments = $rows->getCollection()->keyBy('id');
    if ($selected) $modalDocuments->put($selected->id, $selected);
    $modalPermissions = [];
@endphp
@foreach($modalDocuments as $modalDocument)
    @php
        $modalData = $rowData[$modalDocument->id] ?? ($modalDocument->id === $selected?->id ? $selectedData : null);
        $modalRun = $runsById->get($modalDocument->{$module.'_analysis_run_id'});
        if ($modalRun) $modalPermissions[$modalRun->company_id] ??= app(\App\Services\AccessControl::class)->allows(auth()->user(), $module.'.reconcile', $modalRun->company_id);
        $modalCapabilities = ['reconcile' => $modalRun && $modalPermissions[$modalRun->company_id]];
    @endphp
    @if($modalData)
        <template data-invoice-content="{{ $modalDocument->id }}">
            @include('workspace.pages.invoice-document-content', ['selected' => $modalDocument, 'selectedData' => $modalData, 'selectedRun' => $modalRun, 'capabilities' => $modalCapabilities, 'bankLinks' => $bankLinksByDocument[$modalDocument->id] ?? []])
        </template>
    @endif
@endforeach
