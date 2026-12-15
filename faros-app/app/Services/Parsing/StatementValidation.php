<?php

namespace App\Services\Parsing;

use App\Models\BankAccount;
use App\Support\Decimal;

class StatementValidation
{
    public const REQUIRED_CHECKS = ['account_identity', 'currency', 'period', 'opening', 'closing', 'source_headers', 'source_environment', 'all_rows_read', 'pages_complete', 'row_values', 'running_balance', 'closing_equation', 'unique_transactions'];

    public function check(BankAccount $account, array $result, array $rows, ?string $sourceChecksum = null): array
    {
        $m = $result['metadata'];
        $derivedEvidenceValid = app(DerivedStatementBalances::class)->verify(array_replace($result, ['rows' => $rows]));
        $today = now('Asia/Jakarta')->toDateString();
        $checks = [
            'account_identity' => $m['account'] !== null && ($m['account'] === strtoupper($account->account_number)
                || app(StatementAccountConfirmation::class)->matches($account, $m['account'], $sourceChecksum)),
            'currency' => $m['currency'] !== null && $m['currency'] === $account->currency_code,
            'period' => !($result['upload_period']['conflict']??false) && $m['period_start'] !== null && $m['period_end'] !== null && $m['period_start'] <= $m['period_end'] && $m['period_end'] <= now('Asia/Jakarta')->toDateString() && (strtotime($m['period_end']) - strtotime($m['period_start'])) <= 366 * 86400,
            'opening' => $m['opening'] !== null && $derivedEvidenceValid, 'closing' => $m['closing'] !== null && $derivedEvidenceValid,
            'source_headers' => ! $m['ambiguous'], 'source_environment' => ! $m['synthetic'] || $account->environment === 'Testing',
            'all_rows_read' => empty($result['unparsed']) && (count($rows) > 0 || $m['no_transactions']),
            'pages_complete' => $result['pages'] > 0, 'row_values' => true, 'running_balance' => true, 'closing_equation' => false, 'unique_transactions' => true,
        ];
        $balance = $m['opening'];
        $debits = $credits = '0.0000';
        $seen = [];
        $previousDate = null;
        foreach ($rows as $row) {
            if (! empty($row['errors']) || ! isset($row['date'],$row['debit'],$row['credit'],$row['balance'])) {
                $checks['row_values'] = false;
                $checks['running_balance'] = false;

                continue;
            }
            // Missing coverage is already a required period failure, not an invalid transaction value.
            // When the source period is valid, membership must still be verified.
            if ($row['date'] > $today || ($checks['period'] && ($row['date'] < $m['period_start'] || $row['date'] > $m['period_end']))
                || ($previousDate !== null && $row['date'] < $previousDate)) {
                $checks['row_values'] = false;
            }
            $previousDate = $row['date'];
            if (array_diff($row['source_currencies'] ?? [], [$account->currency_code])) {
                $checks['row_values'] = false;
            }
            if (Decimal::cmp($row['debit'], '0') < 0 || Decimal::cmp($row['credit'], '0') < 0 || (Decimal::cmp($row['debit'], '0') > 0) === (Decimal::cmp($row['credit'], '0') > 0)) {
                $checks['row_values'] = false;
            }
            if ($balance !== null) {
                $balance = Decimal::add(Decimal::sub($balance, $row['debit']), $row['credit']);
                if (Decimal::cmp($balance, $row['balance']) !== 0) {
                    $checks['running_balance'] = false;
                }
            }
            $debits = Decimal::add($debits, $row['debit']);
            $credits = Decimal::add($credits, $row['credit']);
            $key = $this->fingerprint($account, $row);
            if (isset($seen[$key])) {
                $checks['unique_transactions'] = false;
            }$seen[$key] = true;
        }
        if ($m['opening'] !== null && $m['closing'] !== null) {
            $checks['closing_equation'] = Decimal::cmp(Decimal::add(Decimal::sub($m['opening'], $debits), $credits), $m['closing']) === 0;
        }

        return ['checks' => $checks, 'validated' => ! in_array(false, $checks, true), 'total_debit' => $debits, 'total_credit' => $credits, 'row_count' => count($rows)];
    }

    public function fingerprint(BankAccount $a, array $row): string
    {
        $native = trim($row['native_id'] ?? '');
        $identity = $native !== '' ? 'native|'.$native : implode('|', [$row['date'], mb_strtoupper(trim($row['reference'] ?? '')), Decimal::of($row['debit']), Decimal::of($row['credit']), Decimal::of($row['balance']), $a->currency_code]);

        return hash('sha256', $a->id.'|'.$a->environment.'|'.$identity);
    }
}
