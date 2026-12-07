<div class="v2-kpis">
@foreach([
 ['Rekening Aktif',$metrics['active_accounts'],'Sesuai sumber dan akses'],
 ['Statement Diterima',$metrics['received_documents'],'Dokumen tervalidasi yang mencakup periode'],
 ['Statement Belum Diterima',$metrics['accounts_without_documents'],'Rekening tanpa dokumen tervalidasi pada periode ini; tenggat '.($metrics['missing_statements']===null?'belum diatur':$metrics['missing_statements'].' kewajiban terlambat')],
 ['Total Transaksi',$metrics['total_transactions'],'Periode terpilih'],
 ['Matched Auto / Manual',$metrics['auto_matched']+$metrics['manual_matched'],'Auto '.$metrics['auto_matched'].' · Manual '.$metrics['manual_matched']],
 ['Perlu Tindakan',$metrics['unmatched']+$metrics['needs_review']+$metrics['partial_matched'],'Menunggu pemeriksaan dan approval']
] as [$title,$value,$note])<article class="v2-kpi"><a href="{{ $loop->index===5?'#exception-queue':'#account-monitoring' }}"><small>{{ $title }}</small><strong>{{ $value===null?'Belum diatur':number_format($value,0,',','.') }}</strong><span>{{ $note }}</span></a></article>@endforeach
</div>
