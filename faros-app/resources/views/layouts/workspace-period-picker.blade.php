@php
    $periodState = request()->attributes->get('faros.workspace_period');
    $periodModule = request()->route('module');
    $today = \Carbon\CarbonImmutable::today('Asia/Jakarta');
    $defaultDate = \Carbon\CarbonImmutable::parse($cutoff ?? $today->toDateString())->locale('id');
    $from = $periodState['from'] ?? request()->query($periodModule === 'bank' ? 'period_start' : 'date_from');
    $to = $periodState['to'] ?? request()->query($periodModule === 'bank' ? 'period_end' : 'date_to');
    if (in_array($periodModule, ['ar', 'ap'], true)) {
        $dates = request()->anyFilled(['date_from', 'date_to'])
            ? [$f['date_from'] ?? null, $f['date_to'] ?? null]
            : [$f['analysis_from'] ?? null, $f['analysis_to'] ?? null];
        if ($dates !== [null, null]) {
            if ($dates !== [$periodState['from'] ?? null, $periodState['to'] ?? null]) {
                $periodState['mode'] = 'range';
            }
            [$from, $to] = $dates;
        }
    }
    $startDate = $from ? \Carbon\CarbonImmutable::parse($from)->locale('id') : null;
    $endDate = $to ? \Carbon\CarbonImmutable::parse($to)->locale('id') : null;
    $periodLabel = match (true) {
        ($periodState['mode'] ?? null) === 'month' => $startDate->translatedFormat('F Y'),
        $from && $from === $to => $startDate->translatedFormat('j M Y'),
        $startDate && $endDate => $startDate->translatedFormat($startDate->year === $endDate->year ? 'j M' : 'j M Y')
            .' – '.$endDate->translatedFormat('j M Y'),
        $startDate !== null => 'Sejak '.$startDate->translatedFormat('j M Y'),
        $endDate !== null => 'Sampai '.$endDate->translatedFormat('j M Y'),
        default => $defaultDate->translatedFormat('F Y'),
    };
    $mode = old('period_mode', $periodState['mode'] ?? (($from || $to) ? 'range' : 'month'));
    $periodErrors = \Illuminate\Support\Arr::only($errors->getMessages(), ['period_mode', 'month', 'from', 'to']);
    $scope = $periodModule === 'bank' ? ['account_id' => ($account ?? null)?->id ?? request('account_id')] : [
        'company_id' => $f['company_id'] ?? request('company_id'),
        'source_id' => $f['source_id'] ?? request('source_id'),
        'snapshot_id' => $f['snapshot_id'] ?? request('snapshot_id'),
        'cutoff' => $cutoff ?? null,
        'currency' => $currency ?? null,
        'balance_basis' => $basis ?? null,
    ];
@endphp
<details class="v3-workspace-period" data-workspace-period @if($periodErrors) open @endif>
    <summary class="ar-period-trigger" aria-label="Periode {{ $periodLabel }}" title="Periode {{ $periodLabel }}">
        <x-ui.icon name="calendar" :size="18"/>
        <span>Periode <strong>{{ $periodLabel }}</strong></span>
        <x-ui.icon name="down" :size="14"/>
    </summary>
    <form method="post" action="{{ route('context.period') }}" class="v3-period-popover">
        @csrf
        <input type="hidden" name="module" value="{{ $periodModule }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @foreach($scope as $name => $value)
            @if(is_scalar($value))
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach
        <fieldset class="v3-period-modes">
            <legend>Pilih periode</legend>
            <label><input type="radio" name="period_mode" value="month" @checked($mode !== 'range')> Bulanan</label>
            <label><input type="radio" name="period_mode" value="range" @checked($mode === 'range')> Rentang tanggal</label>
        </fieldset>
        <div class="v3-period-month">
            <label>Bulan<input type="month" name="month" value="{{ old('month', substr($from ?? $defaultDate->toDateString(), 0, 7)) }}" max="{{ $today->format('Y-m') }}"></label>
        </div>
        <div class="v3-period-range">
            <label>Dari<input type="date" name="from" value="{{ old('from', $from ?? $defaultDate->startOfMonth()->toDateString()) }}" max="{{ $today->toDateString() }}"></label>
            <label>Sampai<input type="date" name="to" value="{{ old('to', $to ?? $defaultDate->toDateString()) }}" max="{{ $today->toDateString() }}"></label>
        </div>
        @foreach($periodErrors as $messages)
            @foreach($messages as $message)
                <p class="control-feedback error" role="alert">{{ $message }}</p>
            @endforeach
        @endforeach
        <label class="v3-period-pin"><input type="checkbox" name="pinned" value="1" @checked(old('pinned', $periodErrors ? false : ($periodState['pinned'] ?? true)))> Sematkan periode</label>
        <div class="control-actions">
            <button type="submit" name="action" value="apply" class="control-button control-primary">Terapkan</button>
            @if(($periodState['pinned'] ?? true) || $from || $to)
                <button type="submit" name="action" value="release" class="control-button" formnovalidate>{{ ($periodState['pinned'] ?? true) ? 'Lepas sematan' : 'Hapus periode' }}</button>
            @endif
        </div>
    </form>
</details>
