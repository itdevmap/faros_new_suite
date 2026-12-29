<?php

namespace App\Services\Reporting;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Parsing\StatementValidation;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\BusinessDate;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Bank document movements only. No SAP snapshots, invoice analysis or matching reads. */
class BankMovementDashboard
{
    public function parameters(User $actor, array $input): array
    {
        $scopes = app(AccessControl::class)->companyScopes($actor, ['reports.view', 'bank.statement.view']);
        $allowed = array_values(array_intersect($scopes['reports.view'], $scopes['bank.statement.view']));
        $today = CarbonImmutable::today('Asia/Jakarta');
        $input += ['company_ids' => $allowed, 'environment' => config('faros.data_partition'),
            'period_start' => $today->startOfMonth()->toDateString(), 'cutoff' => $today->toDateString()];
        $filters = Validator::make($input, [
            'company_ids' => 'present|array|max:100', 'company_ids.*' => 'integer|min:1|distinct',
            'environment' => ['required', Rule::in([config('faros.data_partition')])],
            'source_id' => 'nullable|integer|min:1', 'currency' => 'nullable|regex:/^[A-Z]{3}$/D',
            'period_start' => ['required', 'date_format:Y-m-d', BusinessDate::notAfterToday()],
            'cutoff' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', BusinessDate::notAfterToday()],
        ])->validate();
        $filters['company_ids'] = array_map('intval', $filters['company_ids']);
        abort_if(array_diff($filters['company_ids'], $allowed), 403);
        abort_if(CarbonImmutable::parse($filters['period_start'])->diffInDays($filters['cutoff']) > 365, 422, 'Pilih rentang maksimal satu tahun.');
        if (! empty($filters['source_id'])) {
            $source = SapDataSource::whereKey($filters['source_id'])->whereIn('company_id', $filters['company_ids'])
                ->where('environment', $filters['environment'])->where('is_active', true)->firstOrFail();
            $filters['source_id'] = (int) $source->id;
        }

        return $filters;
    }

    public function read(User $actor, array $input): array
    {
        // Reauthorize content requests independently of the first page.
        $input = $this->parameters($actor, $input);

        return app(BankDisplayReadScope::class)->run(function () use ($input) {
            $accounts = $this->accounts($input);
            if ($accounts->count() > 1000) {
                throw new DomainException('Persempit perusahaan atau sumber untuk menampilkan maksimal 1.000 rekening.');
            }
            $snapshots = $this->snapshots($accounts, $input);
            if ($snapshots->count() > 2000) {
                throw new DomainException('Persempit periode untuk menampilkan maksimal 2.000 dokumen bank.');
            }
            $statements = $this->statements($snapshots);
            $rows = [];
            foreach ($accounts as $account) {
                $row = ['id' => $account->id, 'company_id' => $account->company_id, 'company' => $account->company_label, 'bank' => $account->bank_code,
                    'last_four' => $account->last_four, 'currency' => $account->currency_code,
                    'in' => null, 'out' => null, 'net' => null, 'count' => null, 'covered_days' => 0,
                    'period_days' => (int) CarbonImmutable::parse($input['period_start'])->diffInDays($input['cutoff']) + 1,
                    'status' => 'MISSING', 'note' => 'Belum ada dokumen bank yang disetujui pada periode ini.'];
                $documents = $snapshots->where('bank_account_id', $account->id);
                if ($documents->isNotEmpty()) {
                    try {
                        $rows[] = array_replace($row, $this->accountMovement($account, $documents, $statements, $input));

                        continue;
                    } catch (DomainException|ModelNotFoundException|DecryptException) {
                        $row['status'] = 'UNVERIFIED';
                        $row['note'] = 'Dokumen atau mutasi perlu diperiksa pada Dokumen Bank.';
                    }
                }
                $rows[] = $row;
            }

            return $this->summarize($rows);
        });
    }

    protected function accounts(array $input): Collection
    {
        return BankAccount::whereIn('company_id', $input['company_ids'])->where('environment', $input['environment'])
            ->where('is_active', true)->when($input['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))
            ->when($input['currency'] ?? null, fn ($q, $currency) => $q->where('currency_code', $currency))
            ->select('bank_accounts.*')->selectSub(Company::select('company_code')->whereColumn('companies.id', 'bank_accounts.company_id'), 'company_label')
            ->orderBy('bank_code')->orderBy('company_id')->orderBy('id')->limit(1001)->get();
    }

    protected function snapshots(Collection $accounts, array $input): Collection
    {
        return ApprovedStatementSnapshot::whereIn('bank_account_id', $accounts->modelKeys())
            ->whereIn('company_id', $input['company_ids'])->where('environment', $input['environment'])
            ->where('period_start', '<=', $input['cutoff'])->where('period_end', '>=', $input['period_start'])
            ->orderBy('id')->limit(2001)->get();
    }

    protected function statements(Collection $snapshots): Collection
    {
        return BankStatement::whereIn('id', $snapshots->pluck('bank_statement_id'))->get()->keyBy('id');
    }

    protected function transactions(BankAccount $account, Collection $snapshots, array $input): Collection
    {
        return BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)
            ->whereIn('approved_statement_snapshot_id', $snapshots->pluck('id'))
            ->whereBetween('transaction_date', [$input['period_start'], $input['cutoff']])
            ->orderBy('id')->limit(100001)->get();
    }

    protected function statementRows(BankAccount $account, ApprovedStatementSnapshot $snapshot, ?BankStatement $statement): array
    {
        $payload = $snapshot->payload;
        if (! $statement || $statement->status !== 'approved' || $statement->company_id !== $account->company_id
            || $statement->bank_account_id !== $account->id || $statement->environment !== $account->environment
            || $snapshot->company_id !== $account->company_id || $snapshot->environment !== $account->environment
            || $snapshot->currency_code !== $account->currency_code || $statement->currency_code !== $account->currency_code
            || $statement->period_start !== $snapshot->period_start || $statement->period_end !== $snapshot->period_end
            || ($payload['period_start'] ?? null) !== $snapshot->period_start || ($payload['period_end'] ?? null) !== $snapshot->period_end
            || ($payload['bank_account_id'] ?? null) !== $account->id || ($payload['company_id'] ?? null) !== $account->company_id
            || ($payload['environment'] ?? null) !== $account->environment || ($payload['currency_code'] ?? null) !== $account->currency_code
            || ! hash_equals($snapshot->content_hash, app(SnapshotEvidence::class)->hash($payload))) {
            throw new DomainException('BANK_STATEMENT_EVIDENCE');
        }
        $proof = app(BankDisplayReadScope::class)->statementProof($statement);
        if (! $proof['validation']['validated'] || $proof['rows'] !== ($payload['rows'] ?? null)) {
            throw new DomainException('BANK_STATEMENT_EVIDENCE');
        }
        app(MatchingEvidence::class)->event('statement.snapshot_completed', $snapshot->id, $snapshot->content_hash);

        return $proof['rows'];
    }

    protected function accountMovement(BankAccount $account, Collection $snapshots, Collection $statements, array $input): array
    {
        $expected = $days = [];
        foreach ($snapshots as $snapshot) {
            $rows = $this->statementRows($account, $snapshot, $statements->get($snapshot->bank_statement_id));
            $covered = [];
            for ($day = CarbonImmutable::parse(max($input['period_start'], $snapshot->period_start)); $day->toDateString() <= min($input['cutoff'], $snapshot->period_end); $day = $day->addDay()) {
                $covered[$day->toDateString()] = [];
            }
            foreach ($rows as $source) {
                if ($source['date'] < $input['period_start'] || $source['date'] > $input['cutoff']) {
                    continue;
                }
                $fingerprint = app(StatementValidation::class)->fingerprint($account, $source);
                $amount = ['in' => Decimal::of($source['credit'], negative: false), 'out' => Decimal::of($source['debit'], negative: false), 'date' => $source['date']];
                if (isset($expected[$fingerprint]) && $expected[$fingerprint] !== $amount) {
                    throw new DomainException('BANK_CANONICAL_INTEGRITY');
                }
                $expected[$fingerprint] = $amount;
                if (count($expected) > 100000) {
                    throw new DomainException('BANK_MOVEMENT_LIMIT');
                }
                $covered[$source['date']][$fingerprint] = $amount;
            }
            foreach ($covered as $date => $movements) {
                ksort($movements);
                if (isset($days[$date]) && $days[$date] !== $movements) {
                    throw new DomainException('BANK_STATEMENT_OVERLAP');
                }
                $days[$date] = $movements;
            }
        }
        $transactions = $this->transactions($account, $snapshots, $input);
        if ($transactions->count() > 100000 || $transactions->count() !== count($expected)) {
            throw new DomainException('BANK_CANONICAL_INTEGRITY');
        }
        $verified = app(BankReconciliation::class)->bankBatch($transactions, $input['cutoff'], useDisplayProof: true);
        $incoming = $outgoing = '0.0000';
        foreach ($transactions as $transaction) {
            $original = $expected[$transaction->fingerprint] ?? null;
            if (! $original || ! isset($verified[$transaction->id]) || $original['date'] !== $transaction->transaction_date
                || $original['in'] !== Decimal::of($transaction->credit_amount) || $original['out'] !== Decimal::of($transaction->debit_amount)) {
                throw new DomainException('BANK_CANONICAL_INTEGRITY');
            }
            unset($expected[$transaction->fingerprint]);
            $incoming = Decimal::add($incoming, $original['in']);
            $outgoing = Decimal::add($outgoing, $original['out']);
        }
        if ($expected) {
            throw new DomainException('BANK_CANONICAL_INTEGRITY');
        }
        $periodDays = (int) CarbonImmutable::parse($input['period_start'])->diffInDays($input['cutoff']) + 1;
        $complete = count($days) === $periodDays;

        return ['in' => $incoming, 'out' => $outgoing, 'net' => Decimal::sub($incoming, $outgoing),
            'count' => $transactions->count(), 'covered_days' => count($days), 'status' => $complete ? 'COMPLETE' : 'PARTIAL',
            'note' => $complete ? 'Dokumen mencakup seluruh periode.' : count($days).' dari '.$periodDays.' hari tersedia.'];
    }

    public function summarize(array $accounts): array
    {
        $banks = $totals = [];
        foreach ($accounts as $row) {
            $key = $row['bank'].'|'.$row['currency'];
            $banks[$key] = $this->add($banks[$key] ?? null, $row);
            $totals[$row['currency']] = $this->add($totals[$row['currency']] ?? null, $row);
        }

        return ['accounts' => $accounts, 'banks' => array_values($banks), 'totals' => array_values($totals)];
    }

    private function add(?array $group, array $row): array
    {
        $group ??= ['bank' => $row['bank'], 'currency' => $row['currency'], 'in' => null, 'out' => null, 'net' => null,
            'count' => 0, 'accounts' => 0, 'available' => 0, 'complete' => 0];
        $group['accounts']++;
        if ($row['in'] !== null) {
            $group['available']++;
            $group['complete'] += (int) ($row['status'] === 'COMPLETE');
            foreach (['in', 'out', 'net'] as $amount) {
                $group[$amount] = Decimal::add($group[$amount] ?? '0.0000', $row[$amount]);
            }
            $group['count'] += $row['count'];
        }

        return $group;
    }
}
