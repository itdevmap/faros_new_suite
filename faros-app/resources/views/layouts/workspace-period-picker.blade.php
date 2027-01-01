@php
    $periodModule = request()->route('module');
    $today = \Carbon\CarbonImmutable::today('Asia/Jakarta');
    $filters = $dashboardPage['input'] ?? $input ?? $f ?? [];
    $from = $globalPeriod['from'] ?? $documentIssues['from'] ?? $workspacePeriod['from'] ?? $filters['period_start']
        ?? request()->query('period_start') ?? request()->query('date_from');
    $to = $globalPeriod['to'] ?? $documentIssues['until'] ?? $workspacePeriod['to'] ?? $filters['cutoff']
        ?? request()->query('period_end') ?? request()->query('date_to') ?? $cutoff ?? null;
    if (!$globalPeriod && in_array($periodModule, ['ar', 'ap'], true)) {
        $from = $f['date_from'] ?? $f['analysis_from'] ?? $from;
        $to = $f['date_to'] ?? $f['analysis_to'] ?? $to;
    }
    $calendarDate = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
        && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ? \Carbon\CarbonImmutable::parse($value, 'Asia/Jakarta')->locale('id') : null;
    $endDate = $calendarDate($to) ?? $today->locale('id');
    $startDate = $calendarDate($from) ?? $endDate->startOfMonth();
    $mode = $globalPeriod['mode'] ?? ($from && $to ? ($workspacePeriod['mode'] ?? 'range') : 'month');
    $periodLabel = match (true) {
        $mode === 'month' => $startDate->translatedFormat('F Y'),
        $startDate->isSameDay($endDate) => $endDate->translatedFormat('j M Y'),
        default => $startDate->translatedFormat($startDate->year === $endDate->year ? 'j M' : 'j M Y').' – '.$endDate->translatedFormat('j M Y'),
    };
    $periodErrors = \Illuminate\Support\Arr::only($errors->getMessages(), ['period_mode', 'month', 'from', 'to']);
    $scope = request()->only('company_id', 'company', 'company_ids', 'source_id', 'account_id', 'bank_account_id', 'currency',
        'invoice_module', 'jenis_dokumen', 'document_type', 'kind');
    if (in_array($periodModule, ['bank', 'ar-ap-bank'], true)) {
        $scope['account_id'] ??= ($documentIssues['account'] ?? $account ?? null)?->id;
    }
    $scope['company_ids'] ??= $dashboardPage['input']['company_ids'] ?? null;
    $showDetails = ($dashboardPage['meta']['details_url'] ?? null) && array_intersect((array) $canOpenBank, $scope['company_ids'] ?? []);
@endphp
<details class="v3-workspace-period" data-workspace-period data-global-period @if($periodErrors) open @endif
    @if($periodTab === 'Selisih & Issue') data-bank-findings-period @endif>
    <summary class="v3-period-trigger" @if($isFinanceDashboard) data-dashboard-period-open @endif
        aria-label="Ubah periode global {{ $periodLabel }}" title="Periode {{ $periodLabel }}">
        <x-ui.period-trigger-content prefix="Periode global" :label="$periodLabel" />
    </summary>
    <form method="post" action="{{ route('context.period') }}" class="v3-period-popover" @if($isFinanceDashboard) data-dashboard-period-filter @endif>
        @csrf
        <input type="hidden" name="return_route" value="{{ $periodRoute }}">
        @if($periodModule)<input type="hidden" name="module" value="{{ $periodModule }}">@endif
        @if($periodTab)<input type="hidden" name="tab" value="{{ $periodTab }}">@endif
        @foreach($scope as $name => $value)
            @if($name === 'company_ids')
                @foreach((array) $value as $id)
                    <input type="hidden" name="company_ids[]" value="{{ $id }}">
                @endforeach
            @elseif(is_scalar($value))
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach
        <x-ui.period-fields :mode="old('period_mode', $mode)"
            :month="old('month', $startDate->format('Y-m'))"
            :from="old('from', $startDate->toDateString())"
            :until="old('to', $endDate->toDateString())"
            :max="$today->toDateString()"/>
        @foreach($periodErrors as $messages)
            @foreach($messages as $message)
                <p class="control-feedback error" role="alert">{{ $message }}</p>
            @endforeach
        @endforeach
        <div class="control-actions">
            <button type="submit" name="action" value="apply" class="control-button control-primary">Terapkan global</button>
            @if($globalPeriod)<button type="submit" name="action" value="release" class="control-button" formnovalidate>Reset periode</button>@endif
        </div>
        @if($showDetails)<a href="{{ $dashboardPage['meta']['details_url'] }}" data-premium-nav>Laporan rinci</a>@endif
    </form>
</details>
