@props(['weeks'])
@php
$seriesNames=['budget_ar'=>'Budget AR','actual_ar'=>'Actual AR','budget_ap'=>'Budget AP','actual_ap'=>'Actual AP'];
$values=collect($weeks)->flatMap(fn($w)=>array_map(fn($k)=>$w[$k]??null,[...array_keys($seriesNames),'forecast','actual_cash']))->filter(fn($v)=>$v!==null);
$numbers=$values->map(fn($v)=>(float)$v)->all();
$low=min([0,...$numbers]);$high=max([1,...$numbers]);$range=$high-$low;
$plotY=fn($v)=>220-((float)$v-$low)/$range*190;
$step=520/max(1,count($weeks));$bar=min(17,$step/5);
$plotX=fn($i)=>60+($i+.5)*$step;
$unit=max(abs($low),abs($high))>=1e9?1e9:(max(abs($low),abs($high))>=1e6?1e6:1);
$unitLabel=$unit===1e9?'M':($unit===1e6?'jt':'');
$linePaths=function($key)use($weeks,$plotX,$plotY){$out=[];$segment='';foreach($weeks as $i=>$w){if(($w[$key]??null)===null){if($segment!=='')$out[]=$segment;$segment='';continue;}$segment.=($segment===''?'M':' L').$plotX($i).','.$plotY($w[$key]);}if($segment!=='')$out[]=$segment;return $out;};
@endphp
<div class="canonical-cash-plot">
<svg class="canonical-budget-chart" viewBox="0 0 600 255" role="img" aria-labelledby="budget-chart-title" data-budget-cash-chart>
<title id="budget-chart-title">Budget AR/AP baseline, actual dan saldo akhir dalam scope; data tanpa bukti tidak digambar</title>
@for($tick=0;$tick<=5;$tick++)
@php($value=$low+($high-$low)*$tick/5)
<line x1="60" x2="584" y1="{{ $plotY($value) }}" y2="{{ $plotY($value) }}" stroke="#d5e9df" stroke-dasharray="3 3"/>
@if($values->isNotEmpty())<text x="51" y="{{ $plotY($value)+4 }}" text-anchor="end">{{ number_format($value/$unit,1,',','.') }}{{ $unitLabel }}</text>@endif
@endfor
@forelse($weeks as $index=>$week)
@foreach($seriesNames as $key=>$label)
@if(($week[$key]??null)!==null)
@php($offset=array_search($key,array_keys($seriesNames)))
<rect data-budget-series="{{ $key }}" x="{{ $plotX($index)-2*$bar+$offset*$bar }}" y="{{ min($plotY(0),$plotY($week[$key])) }}" width="{{ $bar-2 }}" height="{{ abs($plotY(0)-$plotY($week[$key])) }}" rx="2" fill="{{ ['budget_ar'=>'#078746','actual_ar'=>'#78d697','budget_ap'=>'#e6aa1c','actual_ap'=>'#f9db7b'][$key] }}"><title>{{ $week['label'] }} {{ $label }}: {{ $week[$key] }}</title></rect>
@endif
@endforeach
<text x="{{ $plotX($index) }}" y="244" text-anchor="middle">{{ $week['label'] }}</text>
@empty
<text x="300" y="130" text-anchor="middle">Belum tersedia; lengkapi bukti dan budget.</text>
@endforelse
@foreach(['forecast','actual_cash'] as $key)
@foreach($linePaths($key) as $path)<path data-cash-series="{{ $key }}" d="{{ $path }}" fill="none" stroke="#078746" stroke-width="2.5" @if($key==='forecast') stroke-dasharray="6 4" @endif/>@endforeach
@foreach($weeks as $index=>$week)@if(($week[$key]??null)!==null)<circle cx="{{ $plotX($index) }}" cy="{{ $plotY($week[$key]) }}" r="3.5" fill="{{ $key==='forecast'?'white':'#078746' }}" stroke="#078746"><title>{{ $week['label'] }} {{ $key }}: {{ $week[$key] }}</title></circle>@endif @endforeach
@endforeach
@if($weeks && $values->isEmpty())<text x="300" y="130" text-anchor="middle">Belum tersedia; tidak ada titik contoh.</text>@endif
</svg></div>
<div class="canonical-chart-legend">@foreach($seriesNames as $key=>$label)<span><i class="legend-{{ $key }}"></i>{{ $label }}</span>@endforeach<span>--- Forecast saldo</span><span>Actual saldo</span></div>
<p class="control-caption">Skala grafik bersifat visual. Nominal exact pada tabel tetap authoritative. Budget baseline berbeda dari rencana invoice; actual mendatang tetap belum tersedia.</p>
