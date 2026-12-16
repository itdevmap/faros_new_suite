@extends('layouts.bank-workspace')

@section('bank-content')
@include('workspace.pages.bank-document-issues')
<div class="bank-monitoring-period">
    @unless($periodError)<strong>{{ $taskTotal }} tugas sesuai filter</strong>@endunless
    <span>Periode mutasi {{ $start }} — {{ $end }}</span>
</div>
@include('workspace.pages.bank-center-filters', ['bankIssues' => true])
<x-ui.card title="Antrean Selisih & Issue" icon="alert">
    @if($periodError)
        <p class="control-feedback" role="status">{{ $periodError }}</p>
    @else
    <div class="control-scroll">
        <table data-bank-issues-table>
            <thead><tr><th>Tanggal</th><th>Rekening</th><th>Referensi</th><th>Alasan Issue</th><th>Nominal Bank</th><th>Status / Prioritas</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($taskRows as $task)
                @php
                    $transaction = $issueTransactions->get($task->bank_transaction_id);
                    $bankAccount = $all->firstWhere('id', $task->bank_account_id);
                    $assignee = $eligibleUsers->firstWhere('id', $task->assignee_id);
                    $dialog = 'bank-issue-'.$task->id;
                    $reason = \App\Support\OperationMessage::forCode($task->reason_code);
                    $matchingUrl = route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Matching',
                        'account_id' => $task->bank_account_id, 'bank_transaction_id' => $task->bank_transaction_id,
                        'period_start' => $start, 'cutoff' => $end]);
                @endphp
                <tr>
                    <td>{{ $transaction?->transaction_date ?? 'Belum tersedia' }}</td>
                    <td>{{ $bankAccount ? $bankAccount->bank_code.' •'.$bankAccount->last_four : 'Belum tersedia' }}</td>
                    <td>{{ $transaction?->reference ?: 'Tanpa referensi' }}<small>#{{ substr($task->bank_transaction_id, 0, 8) }}</small></td>
                    <td>{{ $reason }}</td>
                    <td>{{ $transaction ? app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($transaction->credit_amount, $transaction->debit_amount), $transaction->currency_code) : 'Belum tersedia' }}</td>
                    <td><span class="v2-state">{{ $task->state }}</span><small>{{ $task->priority }} · {{ $assignee?->name ?? ($task->assignee_id ? '#'.$task->assignee_id : 'Belum ditugaskan') }}</small></td>
                    <td>
                        <button type="button" class="control-button" data-control-dialog="{{ $dialog }}" aria-haspopup="dialog">Rincian</button>
                        <dialog id="{{ $dialog }}" class="bank-issue-detail" aria-labelledby="{{ $dialog }}-title">
                            <header>
                                <h3 id="{{ $dialog }}-title">Issue #{{ substr($task->id, 0, 8) }}</h3>
                                <form method="dialog"><button type="submit" class="control-button">Tutup</button></form>
                            </header>
                            <dl>
                                <dt>Alasan</dt><dd>{{ $reason }}</dd>
                                <dt>Status</dt><dd>{{ $task->state }} · {{ $task->priority }}</dd>
                                <dt>Dibuka</dt><dd>{{ \Carbon\CarbonImmutable::parse($task->opened_at, 'UTC')->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</dd>
                                <dt>Penanggung jawab</dt><dd>{{ $assignee?->name ?? ($task->assignee_id ? '#'.$task->assignee_id : 'Belum ditugaskan') }}</dd>
                            </dl>
                            <p><a class="control-link" data-premium-nav href="{{ $matchingUrl }}">Periksa bukti dan kasus di Matching</a></p>
                            <div class="control-actions">
                                @foreach(['claim' => 'Ambil Tugas', 'review' => 'Review', 'hold' => 'Tahan', 'escalate' => 'Eskalasi', 'reopen' => 'Buka Lagi'] as $action => $label)
                                    @if($taskAbilities[$task->company_id][$action === 'claim' ? 'claim' : 'review'] ?? false)
                                        <form method="post" action="{{ route('bank.tasks.change', [$task->id, $action]) }}" data-pending-form>
                                            @include('workspace.pages.v2.source-fields')
                                            <input type="hidden" name="version" value="{{ $task->version }}">
                                            <button class="control-button" data-pending-label="Menyimpan…">{{ $label }}</button>
                                        </form>
                                    @endif
                                @endforeach
                            </div>
                            @if($taskAbilities[$task->company_id]['review'] ?? false)
                                <form method="post" action="{{ route('bank.tasks.change', [$task->id, 'assign']) }}" class="control-actions" data-pending-form>
                                    @include('workspace.pages.v2.source-fields')
                                    <input type="hidden" name="version" value="{{ $task->version }}">
                                    <label>Tugaskan ke<select name="assignee_id" required>
                                        @foreach($assigneeOptions[$task->company_id] ?? [] as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach
                                    </select></label>
                                    <button class="control-button" data-pending-label="Menyimpan…">Tugaskan</button>
                                </form>
                            @endif
                        </dialog>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="ops-empty">Tidak ada tugas rekonsiliasi sesuai filter. Mutasi yang belum diproses dapat diperiksa di Matching.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="control-pagination">{{ $taskRows->links() }}</div>
    @endif
</x-ui.card>
@unless($periodError)
<p class="control-caption"><a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Bank-to-GL']
    + array_filter(['account_id' => $f['account_id'] ?? null, 'cutoff' => $end, 'period_start' => $start])
    + request()->only('snapshot_id', 'statement_snapshot_id')) }}">Periksa selisih saldo dan mutasi di Bank-to-GL</a></p>
@endunless
@endsection
