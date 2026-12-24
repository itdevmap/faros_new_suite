@php
$decimal=\App\Support\Decimal::class;$eligible=[];
foreach($companyForecasts as $p){
 if(in_array($p['company_id'],$holdingCompanyIds,true))continue;
 $values=[];$banks=[];$earliest=null;
 foreach($accounts->where('company_id',$p['company_id']) as $bank){
  if(($bank->liquidity_type??'operating')==='kmk')continue;
  $daily=$dailyAccounts[$bank->id];$free=array_column($daily['days'],'free');if(in_array(null,$free,true)){$values[]=null;continue;}
  $value=$surplus?null:'0.0000';foreach($free as $i=>$cash){$candidate=$surplus?($decimal::cmp($cash,'0')>0?$cash:'0.0000'):($decimal::cmp($cash,'0')<0?$decimal::abs($cash):'0.0000');if($value===null||($surplus?$decimal::cmp($candidate,$value)<0:$decimal::cmp($candidate,$value)>0))$value=$candidate;if(!$surplus&&$decimal::cmp($candidate,'0')>0){$day=$daily['days'][$i]['date'];if(!$earliest||$day<$earliest)$earliest=$day;}}
  $values[]=$value;if($decimal::cmp($value,'0')>0)$banks[]=['bank'=>$bank,'amount'=>$value];
 }
 if(!$values||in_array(null,$values,true)||!$banks)continue;
 $eligible[]=['position'=>$p,'amount'=>$decimal::sum($values),'bank'=>$banks[0]['bank'],'proposal'=>$banks[0]['amount'],'earliest'=>$earliest];
}
@endphp
<div class="control-scroll"><table><thead><tr><th>Pilih</th><th>Perusahaan / Rekening awal pilihan</th><th>Sebelum funding</th><th>Reserve</th><th>{{ $surplus?'Dana bebas minimum harian / Kontribusi':'Kebutuhan harian tersisa / Alokasi' }}</th></tr></thead><tbody>
@forelse($eligible as $entry)@php($p=$entry['position'])<tr><td><input type="checkbox" data-weekly-funding-pick="{{ $surplus?'source':'target' }}" data-bank="{{ $entry['bank']->id }}" data-earliest="{{ $entry['earliest'] }}" aria-label="Gunakan perusahaan {{ $companies->firstWhere('id',$p['company_id'])?->company_code }} pada form"></td><td>{{ $companies->firstWhere('id',$p['company_id'])?->company_code }}<small>{{ $p['accounts'] }} rekening ? {{ $entry['bank']->bank_code }} ?{{ $entry['bank']->last_six }}</small></td><td>{{ $money($p['before_funding']) }}</td><td>{{ $money($p['reserve']) }}</td><td>{{ $money($entry['amount']) }}@if(!$surplus)<small>Mulai {{ $entry['earliest'] }}</small>@endif<input data-weekly-funding-proposal inputmode="decimal" data-wc-amount value="{{ $entry['proposal'] }}" aria-label="Nominal kontribusi atau alokasi pada rekening terpilih"></td></tr>
@empty<tr><td colspan="5">Belum ada posisi {{ $surplus?'surplus':'defisit' }} harian tersisa yang dapat dihitung dari seluruh rekening perusahaan. Saldo atau rencana belum lengkap tidak dianggap nol.</td></tr>@endforelse
</tbody></table></div>
<p class="control-caption">Setelah funding approved yang dijadwalkan; tetap rencana bersyarat. Proposal awal dibatasi rekening terpilih. Validasi sumber, pool, minimum cash dan tanggal diperiksa ulang pada submit/approval.</p>
