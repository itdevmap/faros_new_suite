@extends('layouts.dashboard-v3')

@section('title', $tab ?? 'Usulan IP/OP')

@section('content')
    @php($money = app(\App\Support\OperationalDashboard::class))
    @php($inWorkspace = $workspaceModule === 'ar-ap-bank')
    @if($inWorkspace)
        <section class="v3-page-header"><div class="v3-heading-copy"><h1>Rekonsiliasi AR/AP - Bank</h1></div></section>
        @include('workspace.pages.invoice-bank-tabs', ['periodFilters' => $filters])
    @else
        <section class="ops-heading">
            <div class="v3-heading-copy">
                <h1>Usulan IP/OP</h1>
                <p>{{ $source->company_db }} · {{ $account->bank_code }} •{{ $account->last_six }} · {{ $account->currency_code }}</p>
            </div>
        </section>
    @endif
    @if(session('status'))
        <p class="control-feedback" role="status">{{ session('status') }}</p>
    @endif
    @if(session('control_error') || !empty($message))
        <p class="control-feedback error" role="alert">{{ session('control_error') ?? $message }}</p>
    @endif
    @if($errors->any())
        <p class="control-feedback error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if($inWorkspace && $accounts->isEmpty())
        <x-ui.card title="IP/OP Otomatis" icon="sync">
            <p class="ops-empty" role="status">Belum ada rekening aktif yang terhubung ke sumber SAP yang dipilih.</p>
        </x-ui.card>
    @elseif($inWorkspace)
        <x-ui.card title="IP/OP Otomatis" icon="sync">
            <form class="control-filter" method="get" action="{{ route('workspace.show', ['module' => 'ar-ap-bank']) }}">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @foreach(\Illuminate\Support\Arr::except($filters, ['account_id']) as $name => $value)
                    @if($value !== null)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
                @endforeach
                <label>Rekening bank
                    <select name="account_id" required>
                        <option value="">Pilih rekening</option>
                        @foreach($accounts as $option)
                            <option value="{{ $option->id }}" @selected($account?->id === $option->id)>{{ $option->bank_code }} · ••••{{ $option->last_six }} · {{ $option->currency_code }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="control-button control-primary">Periksa temuan</button>
            </form>
            <p class="control-caption">Sumber snapshot {{ $source->company_db }}.</p>
        </x-ui.card>
    @endif
    @if($account)
    <x-ui.card title="Temuan yang memenuhi syarat" icon="search">
        @unless($inWorkspace)
          <form class="control-filter" method="get" action="{{ route('bank.z-payments.index') }}">
            <input type="hidden" name="account_id" value="{{ $account->id }}">
            <label>Dari <input type="date" name="period_start" value="{{ $filters['period_start'] }}" required></label>
            <label>Sampai <input type="date" name="period_end" value="{{ $filters['period_end'] }}" required></label>
            <button type="submit" class="control-button">Periksa temuan</button>
            <a class="control-link" href="{{ route('workspace.show', ['module' => 'bank', 'tab' => 'Selisih & Issue'] + $filters) }}">Kembali ke Temuan</a>
          </form>
        @endunless
        @forelse($candidates as $key => $candidate)
            <details class="control-card" data-z-payment-candidate>
                <summary>{{ $candidate['payment_type'] }} · Invoice {{ $candidate['invoice_number'] }} · {{ $money->money($candidate['outstanding'], $candidate['currency']) }}</summary>
                <p>{{ $candidate['partner'] }} · {{ count(array_unique(array_column($candidate['allocations'], 'mutation_id'))) }} mutasi</p>
                @php($allocated = \App\Support\Decimal::sum(array_column($candidate['allocations'], 'amount')))
                <p class="control-caption" data-payment-balance-check>
                    Invoice Open · Outstanding {{ $money->money($candidate['outstanding'], $candidate['currency']) }} ·
                    Total alokasi {{ $money->money($allocated, $candidate['currency']) }} ·
                    Selisih {{ $money->money(\App\Support\Decimal::sub($candidate['outstanding'], $allocated), $candidate['currency']) }}
                </p>
                @include('workspace.pages.z-payment-allocations', ['allocations' => $candidate['allocations']])
                @if($historyVerified && Gate::allows('faros', [$candidate['module'].'.reconcile', $account->company_id]))
                    <form method="post" action="{{ route('bank.z-payments.store') }}">
                        @include('workspace.pages.v2.source-fields')
                        @if($inWorkspace)<input type="hidden" name="return_to_workspace" value="1">@endif
                        @foreach($filters as $name => $value)
                            @if($value !== null)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
                        @endforeach
                        <input type="hidden" name="invoice" value="{{ $key }}">
                        <button type="submit" class="control-button control-primary">Buat usulan</button>
                    </form>
                @endif
            </details>
        @empty
            @if($matchedMutations !== null)
                @if($matchedMutations === 0)
                    <p class="ops-empty">Belum ada pasangan mutasi dan JE yang terverifikasi untuk rekening dan periode ini.</p>
                @elseif($matchedMutations === $paymentOriginMutations)
                    <p class="ops-empty">Seluruh {{ $matchedMutations }} mutasi yang terverifikasi terkait IP/OP yang sudah tercatat di SAP. Mutasi tersebut tidak dibuatkan usulan baru.</p>
                @else
                    <p class="ops-empty">Dari {{ $matchedMutations }} mutasi yang terverifikasi, belum ada alokasi yang terbukti menutup seluruh outstanding satu invoice.
                        @if($paymentOriginMutations > 0){{ $paymentOriginMutations }} mutasi terkait IP/OP yang sudah tercatat di SAP.@endif
                    </p>
                @endif
                @if($matchedMutations > 0)
                    <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'ar-ap-bank', 'source_id' => $source->id,
                        'period_start' => $filters['period_start'], 'period_end' => $filters['period_end']]) }}">Lihat Invoice &amp; Bank</a>
                @endif
            @endif
        @endforelse
        @if($balanceMismatchInvoices > 0)
            <p class="control-caption">{{ $balanceMismatchInvoices }} invoice Open memiliki total alokasi yang berbeda dari saldo outstanding.</p>
        @endif
        {{ $candidates->links() }}
    </x-ui.card>

    @if($workflowAvailable)
    <x-ui.card title="Review dan Approval" icon="shield">
        @if($historyVerified)
            @php($statuses=['draft'=>'Menunggu review','reviewed'=>'Menunggu approval','approved'=>'Disetujui di FAROS','cancelled'=>'Dibatalkan'])
            @forelse($proposals as $proposal)
                @php($data=$proposal->payload)
                <details class="control-card" data-z-payment-status="{{ $proposal->status }}">
                    <summary>{{ $data['payment_type'] }} · Invoice {{ $data['invoice_number'] }} · {{ $statuses[$proposal->status] }}</summary>
                    <p>{{ $data['partner'] }} · {{ $money->money($data['outstanding'], $data['currency']) }} · {{ $proposal->period_start }} – {{ $proposal->cutoff }}</p>
                    @if($proposal->status === 'approved')
                        @if(!$apiAllowed)<p class="control-caption">Pengiriman API dibatasi ke CompanyDB SAP dummy Z yang diizinkan.</p>@endif
                        @can('faros', [$proposal->module.'.approve', $account->company_id])
                            <a class="control-link" href="{{ route('bank.z-payments.payload-draft', ['proposal' => $proposal->id, 'account_id' => $account->id]) }}" target="_blank" rel="noopener">Pratinjau payload API</a>
                            @if($proposal->module === 'ar' && $incomingAvailable)
                                <a class="control-button" href="{{ route('bank.z-payments.cash-flows', ['proposal' => $proposal->id, 'account_id' => $account->id]) }}">Siapkan pengiriman IP</a>
                            @elseif($apiAllowed)
                                <p class="control-caption">{{ $proposal->module === 'ap' ? 'Konektor pengiriman OP belum tersedia.' : 'Konfigurasi pengiriman IP belum lengkap.' }}</p>
                            @endif
                        @endcan
                    @endif
                    @include('workspace.pages.z-payment-allocations', ['allocations' => $data['allocations']])
                    @php($actions=match($proposal->status){'draft'=>['review'=>'Catat review','cancel'=>'Batalkan draft'],'reviewed'=>['approve'=>'Setujui di FAROS','cancel'=>'Batalkan draft'],default=>[]})
                    <div class="control-actions">
                        @foreach($actions as $action => $label)
                            @php($permission=$proposal->module.'.'.($action === 'cancel' ? 'reconcile' : $action))
                            @continue($action === 'cancel' ? auth()->id() !== $proposal->maker_id : in_array(auth()->id(), [$proposal->maker_id, $proposal->reviewer_id], true))
                            @can('faros', [$permission, $account->company_id])
                                <form method="post" action="{{ route('bank.z-payments.transition', ['proposal' => $proposal->id, 'action' => $action]) }}">
                                    @include('workspace.pages.v2.source-fields')
                                    @if($inWorkspace)<input type="hidden" name="return_to_workspace" value="1">@endif
                                    @foreach($filters as $name => $value)
                                        @if($value !== null)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
                                    @endforeach
                                    <input type="hidden" name="version" value="{{ $proposal->version }}">
                                    <button type="submit" class="control-button">{{ $label }}</button>
                                </form>
                            @endcan
                        @endforeach
                    </div>
                </details>
            @empty
                <p class="ops-empty">Belum ada usulan pembayaran untuk rekening ini.</p>
            @endforelse
            {{ $proposals->links() }}
        @endif
    </x-ui.card>
    @else
        <p class="control-feedback" role="status">Penyimpanan draft dan approval FAROS belum siap. Tabel usulan belum terpasang di server ini.</p>
    @endif
    @include('workspace.pages.z-payment-api-history')
    @endif
@endsection
