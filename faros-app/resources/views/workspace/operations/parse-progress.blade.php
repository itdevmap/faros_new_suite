@php($progress=app(\App\Services\Parsing\ParsingProgress::class)->forRun($progressRun))
<div data-parse-progress aria-live="polite">
    @if(config('v2.inventory') && $progressRun?->status==='completed' && in_array($progressRun->parser_version,['faros-inventory-v2.2','faros-inventory-v2.3'],true))
    <a class="control-link" data-premium-nav href="{{ route('parsing.inventory',['module'=>'statements','run'=>$progressRun->id]) }}">Inventaris Accepted / Rejected / Duplicate / Unresolved</a>
    @endif
    <strong data-parse-percent>Parsing: {{ $progress['parsing_percent'] }}%</strong>
    <progress data-parse-bar max="100" @if($progress['total']!==null||$progress['parse_status']==='failed') value="{{ $progress['parsing_percent'] }}" @endif aria-label="Persentase parsing"></progress>
    <small data-parse-count>{{ $progress['parse_status']==='failed'?($progress['recovery_message']??'Parsing gagal; periksa alasan pada hasil dokumen'):($progress['total']===null?'Menunggu jumlah data diketahui':$progress['processed'].'/'.$progress['total'].' '.$progress['unit']) }}</small>
    <strong data-validation-percent>Validasi: {{ $progress['validation_percent'] }}%</strong>
    <progress data-validation-bar max="100" value="{{ $progress['validation_percent'] }}" aria-label="Persentase pemeriksaan wajib yang lulus"></progress>
    <small data-validation-count>{{ $progress['checks_passed'] }}/{{ $progress['checks_total'] }} pemeriksaan wajib lulus</small>
    <small data-validation-state>{{ $progress['validation_state'] }}</small>
    @if($progressRun)
    <div data-validation-explanation @if($progress['checks_passed']===0) hidden @endif>
        <small data-content-state>Isi transaksi: {{ $progress['content_state'] }}</small>
        <small data-period-state>Periode laporan: {{ $progress['period_state'] }}</small>
        <small data-validation-meaning @if(!$progress['period_missing']) hidden @endif>Persentase menunjukkan kelengkapan pemeriksaan, bukan tingkat akurasi CSV.</small>
        <a class="control-link" data-confirm-period-link data-premium-nav @if(!$progress['period_missing']) hidden @endif href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Spreadsheet Mapping','import_id'=>$progressRun->statement_import_id,'environment'=>$environment??null]) }}#csv-period-confirmation">Lengkapi periode unduhan</a>
    </div>
    @endif
    <small data-submission-state>{{ $progress['submission_state'] }}</small>
    @if($progressRun)
    <a class="control-link" data-parse-recovery-link data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Spreadsheet Mapping','import_id'=>$progressRun->statement_import_id,'environment'=>$environment??null]) }}">Buka hasil &amp; tindakan parsing</a>
    @if($progressRun->status==='failed' && $progressRun->error_code==='PARSER_MAPPING_REQUIRED')
    <small data-parse-mapping-help>Susunan kolom belum dikenali. Periksa worksheet dan judul kolom pada dokumen asli; format bank yang berbeda memerlukan mapping yang sesuai. Mengulang scan tanpa memperbaiki mapping tidak menyelesaikan error.</small>
    @endif
    @endif
</div>
