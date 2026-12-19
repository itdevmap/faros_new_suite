@include('workspace.pages.invoice-analysis-range')
@if($mergedWindows ?? [])
    <p class="ar-muted ar-analysis-message" role="status" data-document-analysis-merged>{{ array_sum(array_map('count', $mergedWindows)) }} hasil analisis dipakai untuk periode ini.</p>
@endif
