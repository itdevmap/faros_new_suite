@extends('layouts.dashboard-v3')

@section('title', 'Pengiriman IP')

@section('content')
    <section class="ops-heading"><div class="v3-heading-copy"><h1>Pengiriman IP</h1></div></section>
    <x-ui.card title="Invoice {{ $proposal->payload['invoice_number'] }}" icon="sync">
        <p>{{ $proposal->company_db }} · {{ $proposal->payload['partner'] }} · {{ app(\App\Support\OperationalDashboard::class)->money($proposal->payload['outstanding'], $proposal->payload['currency']) }}</p>
        @if($message)
            <p class="control-feedback error" role="alert">{{ $message }}</p>
        @elseif(!$options)
            <p class="ops-empty">Daftar Cash Flow untuk CompanyDB ini kosong.</p>
        @elseif(!$ready)
            <p class="control-feedback" role="status">Periksa NIK akun dan konfigurasi pengiriman IP.</p>
        @else
            <form method="post" action="{{ route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]) }}" class="control-filter" data-pending-form>
                @csrf
                <input type="hidden" name="account_id" value="{{ $account->id }}">
                <label>Cash Flow
                    <select name="cash_flow_id" required>
                        <option value="">Pilih Cash Flow</option>
                        @foreach($options as $id => $name)
                            <option value="{{ $id }}">{{ $name }} · {{ $id }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="control-button control-primary" data-pending-label="Mengirim IP…">Kirim IP ke {{ $proposal->company_db }}</button>
            </form>
        @endif
        <a class="control-link" href="{{ route('bank.z-payments.index', ['account_id' => $account->id, 'period_start' => $proposal->period_start, 'period_end' => $proposal->cutoff]) }}">Kembali ke usulan IP/OP</a>
    </x-ui.card>
@endsection
