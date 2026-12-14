@php($primaryCandidate=($selectedData['recommendations']??[])[0]??null)
<div class="ar-detail-footer">
<p class="ar-readonly-note"><x-ui.icon name="info" :size="14"/>Skor poin aturan, bukan probabilitas. Approval FAROS terpisah. Tidak menulis ke SAP.</p>
<div class="ar-detail-buttons">
@if(($selectedData['matching_status']??null)==='EXCLUDED')<span class="ar-status">Cancel · tidak diproses</span>@elseif($selectedData['matching_status']==='MATCHED')<span class="ar-status ar-status-matched">Matched otomatis dari SAP</span>@else
<button type="submit" form="ar-candidate-0" class="control-button control-primary" @disabled(!$primaryCandidate||(!$primaryCandidate['eligible']&&!($primaryCandidate['proposal_allowed']??false))||!$capabilities['reconcile']) title="{{ $primaryCandidate?'Simpan sesuai bukti dan approval FAROS':'Belum ada kandidat yang memenuhi syarat' }}">{{ ($primaryCandidate['mode']??null)==='UNAPPLIED_PROPOSAL'?'Usulkan & Review':'Cocokkan' }}</button>
@endif
<a data-premium-nav class="control-button" href="{{ $link(['tab'=>'Matching Workspace','selected'=>$selected?->id]) }}">Kandidat Lain</a>
@if($selectedWorkflow['case_id'])
<a data-premium-nav class="control-button" href="{{ $link(['tab'=>'Approval','case_id'=>$selectedWorkflow['case_id']]) }}">{{ $selectedWorkflow['status']==='approved'?'Approved FAROS · Lihat bukti':'Lihat proses review' }}</a>
@elseif($selectedData['matching_status']==='MATCHED'&&in_array($selectedAutoState['status'],['queued','approving'],true))
<span class="ar-status ar-status-matched" role="status">Simpan, review &amp; approval diproses otomatis</span>
@elseif($selectedData['family']==='Invoices'&&!($selectedData['cancelled']??false))<button type="submit" form="ar-draft-review" class="control-button" @disabled(!$capabilities['reconcile'])>Simpan &amp; Review</button>@endif
<button type="button" class="control-button" popovertarget="ar-assign-popover" @disabled(!$capabilities['reconcile']||$selectedData['matching_status']==='EXCLUDED')>Tugaskan</button>
</div></div>
