<details class="v2-filters" id="bank-workspace-filters" @if($bankIssues && (request()->anyFilled(['period_start', 'period_end', 'issue_q', 'issue_reason']) || $periodError)) open @endif>
    <summary>{{ $bankIssues ? 'Filter dan cari tugas' : 'Filter monitoring' }}</summary>
    <form method="get" action="{{ route('workspace.show', ['module' => 'bank']) }}{{ $bankIssues ? '#bank-workspace-filters' : '' }}" class="v2-filter-grid">
        <input type="hidden" name="mode" value="operational">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if($bankIssues && request()->filled('source_id'))
            <input type="hidden" name="source_id" value="{{ request()->query('source_id') }}">
        @endif
        <label>Dari<input type="date" name="period_start" value="{{ $start }}" @if($bankIssues) data-page-period-field @endif required></label>
        <label>Sampai<input type="date" name="period_end" value="{{ $end }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
        <label>Perusahaan<select name="company_id"><option value="">Semua yang diizinkan</option>
            @foreach($companies as $company)<option value="{{ $company->id }}" @selected(($f['company_id'] ?? '') == $company->id)>{{ $company->company_code }}</option>@endforeach
        </select></label>
        <label>Bank<select name="bank"><option value="">Semua bank</option>
            @foreach($filterAccounts->pluck('bank_code')->unique() as $bank)<option @selected(($f['bank'] ?? '') === $bank)>{{ $bank }}</option>@endforeach
        </select></label>
        <label>Rekening<select name="account_id"><option value="">Semua rekening</option>
            @foreach($filterAccounts as $a)<option value="{{ $a->id }}" @selected(($f['account_id'] ?? '') == $a->id)>{{ $a->bank_code }} •{{ $a->last_four }} · {{ $a->currency_code }}</option>@endforeach
        </select></label>
        @if($bankIssues)
            <label>Referensi tepat / awalan ID<input type="search" name="issue_q" value="{{ $f['issue_q'] ?? '' }}" maxlength="128"></label>
            <label>Alasan issue<select name="issue_reason"><option value="">Semua alasan</option>
                @foreach($issueReasons as $reason)<option value="{{ $reason }}" @selected(($f['issue_reason'] ?? '') === $reason)>{{ \App\Support\OperationMessage::forCode($reason) }}</option>@endforeach
            </select></label>
            <label>Status tugas<select name="exception_state"><option value="">Semua tugas aktif</option>
                @foreach(['OPEN','IN_REVIEW','ON_HOLD','ESCALATED','CLOSED'] as $state)<option @selected(($f['exception_state'] ?? '') === $state)>{{ $state }}</option>@endforeach
            </select></label>
            <label>Prioritas<select name="priority"><option value="">Semua</option>
                @foreach(['High','Normal'] as $priority)<option @selected(($f['priority'] ?? '') === $priority)>{{ $priority }}</option>@endforeach
            </select></label>
            <label>Penanggung jawab<select name="assignee_id"><option value="">Semua</option>
                @foreach($eligibleUsers as $member)<option value="{{ $member->id }}" @selected(($f['assignee_id'] ?? '') == $member->id)>{{ $member->name }}</option>@endforeach
            </select></label>
            <label>Jenis kandidat<select name="candidate_type"><option value="">Semua</option>
                @foreach(['IncomingPayments'=>'Incoming Payment','VendorPayments'=>'Outgoing Payment','JournalEntries'=>'Journal Entry','GROUP_PROPOSAL'=>'Usulan Grup'] as $type=>$label)
                    <option value="{{ $type }}" @selected(($f['candidate_type'] ?? '') === $type)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Nominal minimal<input name="amount_min" inputmode="decimal" value="{{ $f['amount_min'] ?? '' }}"></label>
            <label>Nominal maksimal<input name="amount_max" inputmode="decimal" value="{{ $f['amount_max'] ?? '' }}"></label>
            <label>Usia minimal (hari)<input type="number" name="aging_days" min="0" max="3660" value="{{ $f['aging_days'] ?? '' }}"></label>
        @endif
        <button class="control-button control-primary">Terapkan</button>
    </form>
</details>
