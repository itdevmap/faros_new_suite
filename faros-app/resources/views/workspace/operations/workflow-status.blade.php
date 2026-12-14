@if($workflow ?? null)
@if($compact ?? false)
<div class="ops-workflow-compact" data-workflow-status="{{ $workflow['state'] }}">
    <span class="ops-workflow-badge is-{{ $workflow['tone'] }}">{{ $workflow['label'] }}</span>
    <span class="ops-workflow-small"><span aria-hidden="true">{{ $workflow['steps'][1]['done'] ? '✓' : '○' }}</span> {{ $workflow['review_label'] }}</span>
    @if($workflow['steps'][1]['done'])<small>{{ $workflow['steps'][1]['actor'] }} · {{ $workflow['steps'][1]['time'] }}</small>@endif
    <span class="ops-workflow-small"><span aria-hidden="true">{{ $workflow['steps'][2]['done'] ? '✓' : '○' }}</span> {{ $workflow['approval_label'] }}</span>
    @if($workflow['steps'][2]['done'])<small>{{ $workflow['steps'][2]['actor'] }} · {{ $workflow['steps'][2]['time'] }}</small>@endif
    @if($workflow['statement_id'])<a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Review & Approval','statement_id'=>$workflow['statement_id'],'environment'=>$workflow['environment']]) }}">{{ $workflow['state']==='approved' ? 'Lihat jejak persetujuan' : 'Lihat tahap & tindakan' }} →</a>@endif
</div>
@else
<section class="ops-workflow-panel is-{{ $workflow['tone'] }}" data-workflow-status="{{ $workflow['state'] }}" aria-labelledby="workflow-document-heading">
    <div class="ops-workflow-top"><div><p class="ops-workflow-eyebrow">ALUR PERSETUJUAN DOKUMEN · #{{ substr($workflow['import_id'],0,8) }} · VERSI {{ $workflow['version'] }}</p><h2 id="workflow-document-heading">{{ $workflow['label'] }}</h2></div><button type="button" class="control-button" data-refresh-preview><x-ui.icon name="sync" :size="16"/>Perbarui Status</button></div>
    <ol class="ops-workflow-steps" aria-label="Tahap review dan approval">
        @foreach($workflow['steps'] as $step)
        <li class="{{ $step['done']?'is-done':'is-pending' }}"><span class="ops-workflow-marker" aria-hidden="true">{{ $step['done']?'✓':$loop->iteration }}</span><div><strong>{{ $step['title'] }}</strong><span class="ops-workflow-step-status">{{ $step['done']?'Selesai':'Belum selesai' }}</span>@if($step['done'])<span>{{ $step['actor'] }}</span><time>{{ $step['time'] }}</time>@else<span>{{ $loop->last?'Menunggu persetujuan untuk rekonsiliasi':($loop->first?'Menunggu pengajuan maker':'Menunggu pemeriksaan reviewer') }}</span>@endif</div></li>
        @endforeach
    </ol>
    <div class="ops-workflow-next"><x-ui.icon :name="$workflow['state']==='approved'?'shield':'info'" :size="21"/><p role="status">{{ $workflow['next'] }}</p></div>
    <p class="ops-workflow-footnote">Persetujuan dokumen memberi izin penggunaan pada rekonsiliasi. Hasil pencocokan bank/SAP ditampilkan terpisah di menu Rekonsiliasi Bank.</p>
    <small class="ops-workflow-asof">Status dimuat {{ now('Asia/Jakarta')->format('d M Y H:i') }} WIB. Gunakan Perbarui Status untuk melihat tindakan dari pengguna lain.</small>
</section>
@endif
@endif
