@props([
    'mode' => 'month', 'month' => null, 'from' => null, 'until' => null, 'max' => null,
    'modeName' => 'period_mode', 'monthName' => 'month', 'fromName' => 'from', 'untilName' => 'to',
])
<fieldset class="v3-period-modes" data-period-modes>
    <legend>Pilih periode</legend>
    <label><input type="radio" @if($modeName) name="{{ $modeName }}" @endif value="month" data-period-mode="month" @checked($mode !== 'range')> Bulanan</label>
    <label><input type="radio" @if($modeName) name="{{ $modeName }}" @endif value="range" data-period-mode="range" @checked($mode === 'range')> Rentang tanggal</label>
</fieldset>
<div class="v3-period-month">
    <label>Bulan<input type="month" @if($monthName) name="{{ $monthName }}" @endif value="{{ $month }}" @if($max) max="{{ substr($max, 0, 7) }}" @endif data-period-month></label>
</div>
<div class="v3-period-range" data-period-range>
    <label>Dari<input type="date" @if($fromName) name="{{ $fromName }}" @endif value="{{ $from }}" @if($max) max="{{ $max }}" @endif data-period-from></label>
    <label>Sampai<input type="date" @if($untilName) name="{{ $untilName }}" @endif value="{{ $until }}" @if($max) max="{{ $max }}" @endif data-period-until></label>
</div>
