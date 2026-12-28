<?php

namespace App\Services\Reconciliation;

use App\Models\{ApprovedStatementSnapshot, BankAccount, BankStatement, Company, User};
use App\Services\{AccessControl, Parsing\StatementEvidence};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Display only: registered accounts of one authenticated company/source, at one date. */
class BankBalanceOverview
{
    public function read(User $actor, string $snapshotId, string $cutoff, string $balanceDate, ?string $statementId = null, bool $pairedOnly = false, bool $prepareBalances = false, ?string $currencyCode = null, ?string $movementFrom = null): array
    {
        $prepareBalances = ($prepareBalances || \App\Support\InlineDisplayRead::active()) && ! \App\Support\InlineDisplayRead::cacheOnly();
        return DB::transaction(function () use ($actor, $snapshotId, $cutoff, $balanceDate, $statementId, $pairedOnly, $prepareBalances, $currencyCode, $movementFrom) {
            $reader = app(SnapshotEvidence::class);
            $context = $reader->publishedContext($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
            $snapshot = $context['snapshot'];
            app(AccessControl::class)->authorize($actor, 'bank.match.view', $snapshot->company_id);
            $start = app(SapActivityWindow::class)->start($context);
            if ($balanceDate < $start || $balanceDate > $cutoff) {
                throw new DomainException('BANK_COMPARISON_WINDOW');
            }
            $movementFrom = $movementFrom !== null && $movementFrom >= $start && $movementFrom <= $balanceDate ? $movementFrom : null;
            $accounts = BankAccount::where('company_id', $snapshot->company_id)
                ->where('sap_data_source_id', $snapshot->sap_data_source_id)
                ->where('environment', $snapshot->environment)->where('is_active', true)->orderBy('id')->get();
            $mappingCounts = $accounts->pluck('gl_account')->filter()->map(fn ($code) => strtolower($code))->countBy();
            if ($currencyCode !== null) {
                $accounts = $accounts->where('currency_code', $currencyCode);
            }
            $statements = ApprovedStatementSnapshot::whereIn('bank_account_id', $accounts->modelKeys())
                ->where('company_id', $snapshot->company_id)->where('environment', $snapshot->environment)
                ->where('period_end', $balanceDate)->orderByDesc('approved_at')->orderBy('id')->get()->groupBy('bank_account_id');
            // The selected account must use the exact same approved evidence as its detail.
            // Other accounts continue to use their latest same-date approved statement.
            if ($statementId !== null) {
                $selected = $statements->flatten(1)->firstWhere('id', $statementId);
                $selectedAccount = $selected ? $accounts->firstWhere('id', $selected->bank_account_id) : null;
                if (! $selectedAccount || $selected->currency_code !== $selectedAccount->currency_code) {
                    throw new DomainException('BANK_COMPARISON_WINDOW');
                }
                $statements->put($selected->bank_account_id, collect([$selected]));
            }
            $coverage = $context['coverage'];
            $complete = ($coverage['journal_collection_checked'] ?? false) === true
                && (($coverage['first_journal_date'] ?? null) === null || $snapshot->period_start <= $coverage['first_journal_date']);
            $groups = []; $gl = [];
            $balanceEvidence = null;
            $openingEvidence = app(BankGlOpeningEvidence::class);
            $openingState = $openingEvidence->state($snapshotId);
            foreach ($accounts as $account) {
                $currency = $account->currency_code;
                $row = ['id' => $account->id, 'bank' => $account->bank_code, 'last_four' => $account->last_four, 'last_six' => $account->last_six,
                    'coa' => $account->gl_account, 'bank_balance' => null, 'gl_balance' => null,
                    'bank_status' => 'Belum ada rekening koran approved pada tanggal ini',
                    'gl_status' => $account->gl_account ? 'Riwayat jurnal / saldo awal GL belum lengkap' : 'COA belum dipetakan',
                    'shared_coa' => $account->gl_account && $mappingCounts->get(strtolower($account->gl_account), 0) > 1,
                    'difference' => null, 'pending' => false, 'statement_id' => null];
                $statement = ($statements[$account->id] ?? collect())->firstWhere('currency_code', $currency);
                if ($statement) {
                    try {
                        $payload = $statement->payload;
                        $original = BankStatement::findOrFail($statement->bank_statement_id);
                        if ($original->status !== 'approved' || $original->bank_account_id !== $account->id
                            || ! hash_equals($statement->content_hash, app(SnapshotEvidence::class)->hash($payload))
                            || ! app(StatementEvidence::class)->check($original)['validation']['validated']) {
                            throw new DomainException('BANK_STATEMENT_EVIDENCE');
                        }
                        $row['bank_balance'] = D::of($payload['closing_balance']);
                        $row['statement_id'] = $statement->id;
                        $row['bank_status'] = 'Rekening koran approved';
                    } catch (DomainException $e) {
                        $row['bank_status'] = 'Bukti rekening koran perlu diperiksa administrator';
                    }
                }
                $needGl = !$pairedOnly || $row['bank_balance'] !== null;
                $opening = $needGl && ! $complete && $account->gl_account ? $openingEvidence->opening($context, $account, $balanceDate) : null;
                if (! $complete && $opening === null && $account->gl_account) {
                    if (in_array($openingState['status'], ['queued', 'running'], true)) {
                        $row['gl_status'] = ($openingState['status'] === 'queued' ? 'Menunggu pemeriksaan saldo awal GL' : 'Memeriksa bukti saldo awal GL').' ('.(int)($openingState['progress'] ?? 0).'%)';
                        $row['pending'] = true;
                    } elseif ($openingState['status'] === 'failed') {
                        $row['gl_status'] = 'Pemeriksaan saldo awal GL belum berhasil; lihat status pengambilan GL di atas';
                    }
                }
                if ($needGl && ($complete || $opening !== null) && $account->gl_account && ! ($currencyCode !== null && $row['shared_coa'])) {
                    $key = $currency.'|'.$account->gl_account;
                    if (! isset($gl[$key])) {
                        if ($prepareBalances && $balanceEvidence === null) {
                            try {
                                $balanceEvidence = $reader->readBankBalances($snapshotId, $cutoff, $accounts->pluck('gl_account')->filter()->unique()->all());
                            } catch (DomainException $error) {
                                if ($error->getMessage() !== 'RECON_SNAPSHOT_MEMORY_BUDGET') {
                                    throw $error;
                                }
                                $prepareBalances = false;
                            }
                        }
                        try {
                            $fullLines = true;
                            if ($balanceEvidence !== null) {
                                $evidence = $balanceEvidence;
                                $evidence['objects']['JournalEntries'] = $balanceEvidence['balance_journals'][$account->gl_account] ?? [];
                                $p = ['lines' => app(BankReconciliation::class)->lines($evidence, $account, $cutoff)];
                            } else {
                                $projection = app(BankWorkspaceProjection::class);
                                $p = null;
                                if ($movementFrom !== null) {
                                    try {
                                        $p = \App\Support\InlineDisplayRead::cached(fn () => $projection
                                            ->read($actor, $account->id, $snapshotId, $cutoff, linesOnly: true, deferBuild: true));
                                    } catch (DomainException $error) {
                                        if ($error->getMessage() !== 'BANK_PROJECTION_PENDING') {
                                            throw $error;
                                        }
                                    }
                                }
                                $fullLines = $p !== null;
                                $p ??= $projection->read($actor, $account->id, $snapshotId, $cutoff, dailyOnly: true, deferBuild: true);
                            }
                            $lines = array_filter($p['lines'], fn ($line) => $line['date'] <= $balanceDate);
                            $balance = D::add($opening ?? '0.0000', D::sum(array_column($lines, 'signed')));
                            $gl[$key] = ['balance' => $balance,
                                'status' => !empty($p['refreshing']) ? 'Hasil terakhir terverifikasi '.$p['prepared_at'].'; pemeriksaan ulang berjalan' : 'Saldo awal dan mutasi GL terverifikasi', 'refreshing' => !empty($p['refreshing'])];
                            if ($movementFrom !== null) {
                                $gl[$key]['movement'] = $this->periodMovement($lines, $movementFrom, $balance, $fullLines);
                            }
                        } catch (DomainException $e) {
                            $gl[$key] = ['balance' => null, 'status' => match ($e->getMessage()) {
                                'BANK_PROJECTION_PENDING' => 'Menyiapkan saldo GL; muat ulang setelah worker selesai',
                                'BANK_PROJECTION_WORKER_REQUIRED' => 'Worker tampilan belum tersedia',
                                default => 'Bukti / mata uang COA belum dapat diverifikasi',
                            }];
                        }
                    }
                    $row['gl_balance'] = $gl[$key]['balance'];
                    $row['gl_status'] = $gl[$key]['status'];
                    $row['pending'] = !empty($gl[$key]['refreshing']) || str_starts_with($row['gl_status'], 'Menyiapkan saldo GL');
                    if (isset($gl[$key]['movement'])) {
                        $row['gl_movement'] = $gl[$key]['movement'];
                    }
                }
                $groups[$currency][] = $row;
            }
            $result = [];
            foreach ($groups as $currency => $rows) {
                foreach ($rows as &$row) {
                    if (! $row['shared_coa'] && $row['bank_balance'] !== null && $row['gl_balance'] !== null) {
                        $row['difference'] = D::sub($row['bank_balance'], $row['gl_balance']);
                    }
                }
                unset($row);
                $result[] = $this->totals($currency, $rows);
            }
            return ['company' => Company::findOrFail($snapshot->company_id)->only(['company_code', 'company_name']),
                'source_id' => $snapshot->sap_data_source_id, 'environment' => $snapshot->environment,
                'date' => $balanceDate, 'snapshot_cutoff' => $cutoff, 'groups' => $result];
        }, 3);
    }

    private function periodMovement(array $lines, string $from, string $closing, bool $fullLines): array
    {
        $net = $in = $out = '0.0000';
        foreach ($lines as $line) {
            if ($line['date'] < $from) {
                continue;
            }
            $signed = $line['signed'];
            $net = D::add($net, $signed);
            if (D::cmp($signed, '0') < 0) {
                $out = D::sub($out, $signed);
            } else {
                $in = D::add($in, $signed);
            }
        }

        // Daily rows are net movements. They can prove opening, but cannot prove gross flow.
        return ['opening' => D::sub($closing, $net), 'net' => $net,
            'in' => $fullLines ? $in : null, 'out' => $fullLines ? $out : null];
    }

    /** Unknown values remain null; a shared COA contributes once per currency. */
    public function totals(string $currency, array $rows): array
    {
        $bank = []; $gl = []; $mapped = []; $unmapped = 0;
        foreach ($rows as $row) {
            if ($row['bank_balance'] !== null) { $bank[] = $row['bank_balance']; }
            if ($row['coa']) {
                $mapped[$row['coa']] = true;
                if ($row['gl_balance'] !== null) { $gl[$row['coa']] = $row['gl_balance']; }
            } else { $unmapped++; }
        }
        $bankTotal = count($bank) === count($rows) && count($rows) ? D::sum($bank) : null;
        $glTotal = ! $unmapped && count($gl) === count($mapped) && count($mapped) ? D::sum($gl) : null;
        $paired = array_values(array_filter(array_column($rows, 'difference'), fn ($v) => $v !== null));
        return ['currency' => $currency, 'rows' => $rows, 'bank_total' => $bankTotal, 'gl_total' => $glTotal,
            'paired_difference' => count($paired) ? D::sum($paired) : null, 'paired_count' => count($paired),
            'bank_subtotal' => count($bank) ? D::sum($bank) : null, 'gl_subtotal' => count($gl) ? D::sum($gl) : null,
            'bank_known' => count($bank), 'account_count' => count($rows), 'gl_known' => count($gl), 'coa_count' => count($mapped),
            'unmapped' => $unmapped, 'difference' => $bankTotal !== null && $glTotal !== null ? D::sub($bankTotal, $glTotal) : null];
    }
}
