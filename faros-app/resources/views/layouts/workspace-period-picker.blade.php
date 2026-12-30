@php
    $periodState = request()->attributes->get('faros.workspace_period');
    $periodModule = request()->route('module');
    $today = \Carbon\CarbonImmutable::today('Asia/Jakarta');
    $defaultDate = \Carbon\CarbonImmutable::parse($cutoff ?? $today->toDateString())->locale('id');
    $from = $periodState['from'] ?? request()->query(in_array($periodModule, ['bank', 'ar-ap-bank'], true) ? 'period_start' : 'date_from');
    $to = $periodState['to'] ?? request()->query(in_array($periodModule, ['bank', 'ar-ap-bank'], true) ? 'period_end' : 'date_to');
    if ($periodModule === 'bank' && $tab === 'Bank-to-GL' && $from === null && $to === null) {
        $comparisonWindow = $bankGlAnalysis['comparison']['window'] ?? null;
        $from = $comparisonWindow[0] ?? (isset($start, $cutoff) && $start <= $cutoff ? $start : null);
        $to = $comparisonWindow[1] ?? $cutoff ?? null;
    }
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
    $scope = $periodModule === 'bank' ? [
        'account_id' => ($account ?? null)?->id ?? request('account_id'),
        'snapshot_id' => ($snapshot ?? null)?->id,
    ] : [
        'company_id' => $f['company_id'] ?? request('company_id'),
        'source_id' => $f['source_id'] ?? request('source_id'),
        'snapshot_id' => $f['snapshot_id'] ?? request('snapshot_id'),
        'cutoff' => $cutoff ?? null,
        'currency' => $currency ?? null,
        'balance_basis' => $basis ?? null,
    ];
    if ($periodModule === 'ar-ap-bank' && $tab === 'IP/OP Otomatis') {
        $scope['account_id'] = ($account ?? null)?->id;
    }
@endphp
<details class="v3-workspace-period" data-workspace-period @if($periodErrors) open @endif>
    <summary class="ar-period-trigger v3-period-trigger" aria-label="Periode {{ $periodLabel }}" title="Periode {{ $periodLabel }}">
        <x-ui.period-trigger-content :label="$periodLabel" />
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
        <x-ui.period-fields :mode="$mode"
            :month="old('month', substr($from ?? $defaultDate->toDateString(), 0, 7))"
            :from="old('from', $from ?? $defaultDate->startOfMonth()->toDateString())"
            :until="old('to', $to ?? $defaultDate->toDateString())"
            :max="$today->toDateString()"/>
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
