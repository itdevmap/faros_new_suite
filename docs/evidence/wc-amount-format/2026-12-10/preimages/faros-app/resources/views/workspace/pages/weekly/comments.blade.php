@php
$commentEvents=\App\Models\AuditEvent::where('entity_type','cash_workflow')->where('entity_id',$case->id)->where('action','cash.weekly_comment')->orderByDesc('sequence')->paginate(10,['*'],'weekly_comment_page')->withQueryString();
$comments=[];$commentError=false;
try{foreach($commentEvents as $event){if(!app(\App\Services\AuditTrailService::class)->authenticate($event->id))throw new \DomainException('WEEKLY_COMMENT_INTEGRITY');$text=\Illuminate\Support\Facades\Crypt::decryptString($event->after_data['description']);if(!hash_equals($event->after_data['checksum'],hash('sha256',$text)))throw new \DomainException('WEEKLY_COMMENT_INTEGRITY');$comments[]=['text'=>$text,'actor'=>$event->actor_id,'version'=>$event->after_data['version'],'date'=>$event->occurred_at?->timezone('Asia/Jakarta')];}}catch(\Throwable){$comments=[];$commentError=true;}
@endphp
@if($commentError)<p class="control-error">Catatan tidak dapat diverifikasi. Hubungi administrator untuk memeriksa audit trail.</p>
@elseif($comments)<h4>Catatan Review & Riwayat Pengembalian</h4>@foreach($comments as $comment)<blockquote><p>{{ $comment['text'] }}</p><small>Aktor #{{ $comment['actor'] }} · versi {{ $comment['version'] }} · {{ $comment['date'] }}</small></blockquote>@endforeach<div class="control-pagination">{{ $commentEvents->links() }}</div>@endif
