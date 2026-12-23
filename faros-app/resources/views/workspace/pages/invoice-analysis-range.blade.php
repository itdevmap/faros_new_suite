@foreach($targets as $target)
    @continue(!($target['needs_analysis'] ?? false) || !$target['can_analyze'])
    @php
        $firstDate = $target['snapshot']->period_start;
        $lastDate = min($target['snapshot']->period_end, $cutoff);
        $from = $f['date_from'] ?? $f['analysis_from'] ?? null;
        $to = $f['date_to'] ?? $f['analysis_to'] ?? null;
        $analysisEnd = $to ? min($to, $lastDate) : null;
        $validRange = $from && $analysisEnd && $from >= $firstDate && $from <= $analysisEnd;
    @endphp
    @if($validRange)
        <form method="post" action="{{ route($module.'.analysis') }}" class="ar-analysis-message" data-pending-form data-document-analysis-start>
            @include('workspace.pages.v2.source-fields')
            <input type="hidden" name="sap_snapshot_id" value="{{ $target['snapshot']->id }}">
            <input type="hidden" name="cutoff" value="{{ $cutoff }}">
            <input type="hidden" name="currency" value="{{ $currency }}">
            <input type="hidden" name="analysis_from" value="{{ $from }}">
            <input type="hidden" name="analysis_to" value="{{ $analysisEnd }}">
            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            @if(count($targets) > 1)<small>{{ $target['source']->company_db }}</small>@endif
            <button type="submit" class="control-button control-primary" data-pending-label="Mengantrekan…">
                Jalankan Analisis {{ $from }} – {{ $analysisEnd }}
            </button>
        </form>
    @elseif($from && $to)
        <p class="ar-muted ar-analysis-message">Hasil untuk rentang ini belum tersedia. Bukti {{ $target['source']->company_db }} mencakup {{ $firstDate }} – {{ $lastDate }}.</p>
    @else
        @once
            <p class="ar-muted ar-analysis-message">Pilih tanggal melalui Periode di header untuk membuka hasil analisis.</p>
        @endonce
    @endif
@endforeach
