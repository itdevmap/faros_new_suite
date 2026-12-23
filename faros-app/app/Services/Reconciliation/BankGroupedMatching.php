<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Support\Decimal as D;
use DomainException;

/** Propose groups from native SAP breakdowns or independently identified bank fees. */
class BankGroupedMatching
{
    public function documents(array $objects, array $groupPolicy): array
    {
        if (isset($groupPolicy['general'])) {
            return compact('groupPolicy');
        }
        $journals = array_column($objects['JournalEntries'], null, 'JdtNum');
        $payments = [];
        foreach (['IncomingPayments', 'VendorPayments'] as $family) {
            $payments[$family] = array_column($objects[$family] ?? [], null, 'DocEntry');
        }

        $affiliates = $groupPolicy['strategies']['affiliate_batch']
            ? $this->affiliatePayments($objects, $payments['VendorPayments'], $groupPolicy['formats']) : [];

        return compact('journals', 'payments', 'affiliates', 'groupPolicy');
    }

    public function proposals(BankAccount $account, array $documents, array $lines, iterable $transactions, array $feeOwners): array
    {
        $settings = $documents['groupPolicy'];
        if (isset($settings['general'])) {
            return app(BankGeneralGrouping::class)->proposals($account, $lines, $transactions, $settings['general'], $documents['competition'] ?? []);
        }
        $strategies = $settings['strategies'];
        $formats = $settings['formats'];
        $stop = $settings['ignored_party_tokens'];
        $maxComponents = $settings['max_components'];
        $bank = $bySender = $byDay = $fees = $feeAmounts = [];
        foreach ($transactions as $tx) {
            $signed = D::sub($tx->credit_amount, $tx->debit_amount);
            $signature = $this->normalize($tx->description ?? '');
            if ($signature === '' || D::cmp($signed, '0') === 0) {
                continue;
            }
            $bank[$tx->id] = $tx;
            $byDay[$tx->transaction_date][D::cmp($signed, '0')][D::abs($signed)][] = $tx;
            $bySender[$tx->transaction_date][D::cmp($signed, '0')][$signature][D::abs($signed)][] = $tx;
        }
        foreach ($lines as $line) {
            if ($strategies['bank_fee'] && $line['relationship_proven'] && D::cmp($line['signed'], '0') < 0 && $this->feeText($line['description'], $formats['bank_fee'])) {
                $fees[$line['date']][$line['key']] = $line;
                $feeAmounts[$line['date']][$line['amount']][$line['key']] = $line;
            }
        }
        $transferAmounts = [];
        if ($documents['affiliates'] ?? []) {
            foreach ($lines as $line) {
                if ($line['relationship_proven'] && D::cmp($line['signed'], '0') < 0) {
                    $transferAmounts[$line['date']][$line['amount']][] = $line['key'];
                }
            }
        }

        $receiptBreakdowns = [];
        $groups = $strategies['card_payment_fee']
            ? $this->cardFeeGroups($lines, $bank, $feeOwners, $formats, ($settings['legacy_pairs_only'] ?? false) ? 2 : $maxComponents) : [];
        foreach ($lines as $key => $line) {
            if (! $line['relationship_proven']) {
                continue;
            }
            $journal = $documents['journals'][$line['journal_key']];
            $payment = $documents['payments'][$line['document_type']][$line['doc_entry']] ?? [];
            $parts = $this->components($account, $line, $journal, $payment, $maxComponents);
            if ($line['document_type'] === 'IncomingPayments' && $parts !== []) {
                $receiptBreakdowns[$key] = $parts;
            }
            if ($strategies['affiliate_batch'] && $parts === [] && ($group = $this->affiliateGroup($account, $line, $payment, $documents, $bySender, $transferAmounts))) {
                $groups[] = $group;
            }
            if ($strategies['sap_breakdown'] && $parts !== []) {
                $sign = D::cmp($line['signed'], '0');
                foreach ($bySender[$line['date']][$sign] ?? [] as $signature => $pool) {
                    $sample = reset($pool)[0];
                    $glText = $line['description'].' '.($line['business_partner_name'] ?? '').' '.($journal['Memo'] ?? '');
                    $reference = trim((string) $sample->reference);
                    if (! $this->sharedParty((string) $signature, $glText, $stop, true)
                        && ($reference === '' || ! in_array($reference, $line['references'], true))) {
                        continue;
                    }
                    $allocations = [];
                    $ambiguous = false;
                    foreach (array_count_values($parts) as $amount => $quantity) {
                        $matches = $pool[$amount] ?? [];
                        if (count($matches) < $quantity) {
                            continue 2;
                        }
                        $ambiguous = $ambiguous || count($matches) > $quantity;
                        foreach (array_slice($matches, 0, $quantity) as $tx) {
                            $allocations[] = $this->allocation($tx, $key, (string) $amount);
                        }
                    }
                    $groups[] = $this->group('sap_breakdown', $allocations, $ambiguous);
                }
            }
            if (! $strategies['bank_fee'] || D::cmp($line['signed'], '0') >= 0 || isset($fees[$line['date']][$key])) {
                continue;
            }
            foreach ($fees[$line['date']] ?? [] as $fee) {
                $combined = D::add($line['amount'], $fee['amount']);
                $matches = $byDay[$line['date']][-1][$combined] ?? [];
                foreach ($matches as $tx) {
                    if ($this->feeText($tx->description ?? '', $formats['bank_fee']) || D::cmp($line['amount'], $fee['amount']) <= 0
                        || ! $this->sharedParty($tx->description, $line['description'], $stop)
                        || ! $this->sharedParty($tx->description, $fee['description'], $stop)
                        || ! $this->sharedParty($line['description'], $fee['description'], $stop)) {
                        continue;
                    }
                    $allocations = [$this->allocation($tx, $key, $line['amount']), $this->allocation($tx, $fee['key'], $fee['amount'])];
                    // Build the complete plan from source rows, not yesterday's
                    // reservation owners. A retry starts with clean provisional
                    // capacity and must prove the same standalone fee allocation.
                    $alternativeFees = $feeAmounts[$line['date']][$fee['amount']] ?? [];
                    unset($alternativeFees[$fee['key']]);
                    $otherIds = array_values(array_map(fn ($other) => $other->id, array_filter(
                        $byDay[$line['date']][-1][$fee['amount']] ?? [],
                        fn ($other) => $this->feeText($other->description ?? '', $formats['bank_fee'])
                            && ! $this->sharedParty($other->description, $fee['description'], $stop)
                            && count(array_filter($alternativeFees, fn ($candidate) => $this->sharedParty($other->description, $candidate['description'], $stop))) > 0
                    )));
                    $ambiguous = collect($byDay[$line['date']][-1][$fee['amount']] ?? [])->contains(fn ($other) => $this->feeText($other->description ?? '', $formats['bank_fee']) && $this->sharedParty($other->description, $fee['description'], $stop)
                    );
                    if ($otherIds !== []) {
                        $other = count($otherIds) === 1 ? ($bank[$otherIds[0]] ?? null) : null;
                        $alternatives = $feeAmounts[$line['date']][$fee['amount']] ?? [];
                        unset($alternatives[$fee['key']]);
                        $alternatives = array_values(array_filter($alternatives, fn ($candidate) => $other
                            && $other->transaction_date === $line['date'] && $this->feeText($other->description ?? '', $formats['bank_fee'])
                            && ! $this->sharedParty($other->description, $fee['description'], $stop)
                            && $this->sharedParty($other->description, $candidate['description'], $stop)
                            && D::cmp(D::sub($other->debit_amount, $other->credit_amount), $fee['amount']) === 0));
                        $ambiguous = $ambiguous || count($alternatives) !== 1;
                        if (! $ambiguous) {
                            $allocations[] = $this->allocation($other, $alternatives[0]['key'], $fee['amount']);
                        }
                    }
                    $groups[] = $this->group('bank_fee', $allocations, $ambiguous);
                }
            }
        }

        return [...$groups, ...app(BankSettlementGroups::class)->proposals($account, $documents, $lines, $bank, $byDay, $receiptBreakdowns)];
    }

    private function cardFeeGroups(array $lines, array $bank, array $feeOwners, array $formats, int $maxComponents): array
    {
        $cardLines = $debits = $bankFees = [];
        foreach ($lines as $line) {
            $text = $this->normalize($line['description'] ?? '');
            if (preg_match($formats['card'], $text, $card, PREG_UNMATCHED_AS_NULL)) {
                $issuer = $card['issuerFirst'] ?? $card['issuerSecond'];
                $lastFour = $card['lastFourSecond'] ?? $card['lastFourFirst'];
                $cardLines[$line['date']][$issuer][$lastFour][] = $line;
            }
        }
        foreach ($bank as $tx) {
            if (D::cmp($tx->debit_amount, '0') <= 0 || D::cmp($tx->credit_amount, '0') !== 0
                || ! preg_match($formats['bifast'], $this->normalize($tx->description ?? ''), $transfer, PREG_UNMATCHED_AS_NULL)
                || empty($transfer['destination'])) {
                continue;
            }
            if (isset($transfer['fee'])) {
                $bankFees[$tx->id] = $transfer['destination'];
            } else {
                $debits[$tx->transaction_date][$transfer['destination']][] = $tx;
            }
        }
        $groups = [];
        foreach ($cardLines as $date => $issuers) {
            foreach ($issuers as $issuer => $cards) {
                foreach ($cards as $lastFour => $members) {
                    $group = $this->cardFeeGroup($members, $issuer, (string) $lastFour, $bank, $debits[$date] ?? [], $bankFees, $feeOwners, $lines, $formats['card_fee'], $maxComponents);
                    if ($group !== null) {
                        $groups[] = $group;
                    }
                }
            }
        }

        return $groups;
    }

    private function cardFeeGroup(array $members, string $issuer, string $lastFour, array $bank, array $debits, array $bankFees, array $feeOwners, array $lines, string $feeFormat, int $maxComponents): ?array
    {
        $fee = $principal = [];
        foreach ($members as $line) {
            if (! $line['relationship_proven'] || D::cmp($line['signed'], '0') >= 0) {
                return null;
            }
            if (preg_match($feeFormat, $this->normalize($line['description']))) {
                $fee[] = $line;
            } else {
                $principal[] = $line;
            }
        }
        if (count($fee) !== 1 || count($principal) < 2 || count($principal) > $maxComponents) {
            return null;
        }
        $fee = $fee[0];
        $owners = $feeOwners[$fee['key']] ?? [];
        if (count($owners) !== 1 || ! isset($bankFees[$owners[0]])) {
            return null;
        }
        $bankFee = $bank[$owners[0]];
        $potential = $debits[$bankFees[$bankFee->id]] ?? [];
        if (count($potential) !== 1 || $bankFee->transaction_date !== $fee['date']
            || D::cmp($bankFee->debit_amount, $fee['amount']) !== 0) {
            return null;
        }
        $tx = $potential[0];
        $total = D::sum(array_column($principal, 'amount'));
        if (D::cmp($tx->debit_amount, $total) !== 0 || $tx->approved_statement_snapshot_id !== $bankFee->approved_statement_snapshot_id
            || $tx->currency_code !== $bankFee->currency_code || array_unique(array_column($members, 'currency')) !== [$tx->currency_code]) {
            return null;
        }
        foreach ($lines as $alternative) {
            if ($alternative['relationship_proven'] && $alternative['date'] === $tx->transaction_date
                && D::cmp($alternative['signed'], D::sub('0', $total)) === 0) {
                return null;
            }
        }
        $allocations = [$this->allocation($bankFee, $fee['key'], $fee['amount'])];
        foreach ($principal as $line) {
            $allocations[] = $this->allocation($tx, $line['key'], $line['amount']);
        }

        return $this->group('card_payment_fee', $allocations, false) + [
            'card_fee_proof' => ['issuer' => $issuer, 'last_four' => $lastFour, 'fee_journal' => $fee['key']],
        ];
    }

    private function affiliatePayments(array $objects, array $payments, array $formats): array
    {
        $aliasByAccount = [];
        foreach ($objects['ChartOfAccounts'] ?? [] as $coa) {
            $name = $this->normalize($coa['Name'] ?? $coa['AccountName'] ?? '');
            if (preg_match($formats['affiliate_account'], $name, $match)) {
                $aliasByAccount[$coa['Code']] = $match[1];
            }
        }
        $vendors = [];
        foreach ($objects['PurchaseInvoices'] ?? [] as $invoice) {
            if (! empty($invoice['CardCode']) && ! empty($invoice['CardName'])) {
                $name = trim(preg_replace($formats['vendor_legal_forms'], '', $this->normalize($invoice['CardName'])));
                $vendors[$name][$invoice['CardCode']] = true;
            }
        }
        $proof = [];
        foreach ($payments as $doc) {
            $counter = $doc['CardCode'] ?? '';
            $alias = $aliasByAccount[$counter] ?? null;
            $accounts = $doc['PaymentAccounts'] ?? [];
            if ($alias === null || ($doc['DocType'] ?? null) !== 'rAccount' || ($doc['Cancelled'] ?? null) !== 'tNO'
                || count($accounts) !== 1 || ($accounts[0]['AccountCode'] ?? null) !== $counter) {
                continue;
            }
            $remarks = $this->normalize($doc['JournalRemarks'] ?? '');
            if (! preg_match($formats['legal_payee'], $remarks, $match)
                || ! $this->equalPositiveAmount($doc['TransferSum'] ?? null, $accounts[0]['SumPaid'] ?? null)
                || count($vendors[$match[1]] ?? []) !== 1 || empty($doc['DocNum'])) {
                continue;
            }
            $date = substr($doc['DocDate'] ?? '', 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
                $proof[$alias][$match[1]][$date] = ['date' => $date, 'doc_num' => $doc['DocNum'], 'account' => $counter];
            }
        }

        return $proof;
    }

    private function affiliateGroup(BankAccount $account, array $line, array $payment, array $documents, array $bySender, array $transferAmounts): ?array
    {
        $date = $line['date'];
        $amount = $line['amount'];
        $accounts = $payment['PaymentAccounts'] ?? [];
        $remarks = $payment['JournalRemarks'] ?? '';
        $formats = $documents['groupPolicy']['formats'];
        if (empty($line['account_transfer']) || $line['amount_basis'] !== 'local' || $line['currency'] !== $account->currency_code
            || ($payment['DocType'] ?? null) !== 'rAccount' || ! empty($payment['PaymentInvoices'])
            || count($accounts) !== 1 || empty($line['counter_account']) || ($accounts[0]['AccountCode'] ?? null) !== $line['counter_account']
            || ! $this->equalPositiveAmount($amount, $accounts[0]['SumPaid'] ?? null)
            || count($transferAmounts[$date][$amount] ?? []) !== 1
            || ! preg_match($formats['affiliate_memo'], $remarks, $matched)
            || $this->normalize($remarks) !== $this->normalize($line['description'])) {
            return null;
        }
        $recipients = [];
        $alias = strtoupper($matched[1]);
        foreach ($documents['affiliates'][$alias] ?? [] as $name => $docs) {
            $earlier = array_filter($docs, fn ($doc) => $doc['date'] < $date);
            if ($earlier !== []) {
                $recipients[$name] = $earlier;
            }
        }
        if (count($recipients) !== 1 || count(reset($recipients)) < 2) {
            return null;
        }
        $name = array_key_first($recipients);
        $profile = $documents['groupPolicy'];
        $legacyHalf = ($profile['legacy_pairs_only'] ?? false) ? bcdiv($amount, '2', 4) : null;
        $members = [];
        foreach ($bySender[$date][-1] ?? [] as $signature => $pool) {
            if (preg_match($formats['bank_transfer'], $signature)
                && preg_match(sprintf($formats['bank_payee'], preg_quote($name, '/')), $signature)) {
                if ($legacyHalf !== null) {
                    $pool = array_intersect_key($pool, [$legacyHalf => true]);
                }
                foreach ($pool as $matches) {
                    array_push($members, ...$matches);
                }
            }
        }
        if (count($members) < 2 || count($members) > $profile['max_components']) {
            return null;
        }
        usort($members, fn ($left, $right) => D::cmp($right->running_balance, $left->running_balance));
        $snapshotId = $members[0]->approved_statement_snapshot_id;
        $previous = null;
        $allocations = [];
        foreach ($members as $tx) {
            $debit = D::sub($tx->debit_amount, $tx->credit_amount);
            $reference = trim((string) $tx->reference);
            if ($tx->currency_code !== $account->currency_code || $tx->approved_statement_snapshot_id !== $snapshotId
                || isset($transferAmounts[$date][$debit])
                || ($previous && D::cmp(D::sub($previous->running_balance, $debit), $tx->running_balance) !== 0)
                || ($reference !== '' && ! in_array($reference, $line['references'], true))) {
                return null;
            }
            $allocations[] = $this->allocation($tx, $line['key'], $debit);
            $previous = $tx;
        }
        $parts = array_column($allocations, 'amount');
        if (D::cmp(D::sum($parts), $amount) !== 0
            || ($legacyHalf !== null && count($parts) !== 2)) {
            return null;
        }
        $proof = $recipients[$name];
        krsort($proof);

        return $this->group('affiliate_batch', $allocations, false) + [
            'affiliate_proof' => ['alias' => $alias, 'name' => $name, 'payments' => array_values(array_slice($proof, 0, 2))],
        ];
    }

    private function equalPositiveAmount(mixed $left, mixed $right): bool
    {
        try {
            $amount = D::of($left, 'sap', false);

            return D::cmp($amount, '0') > 0 && D::cmp($amount, D::of($right, 'sap', false)) === 0;
        } catch (DomainException) {
            return false;
        }
    }

    private function components(BankAccount $account, array $line, array $journal, array $payment, int $maxComponents): array
    {
        $foreign = $line['amount_basis'] === 'foreign';
        $bankLines = collect($journal['JournalEntryLines'])->where('AccountCode', $account->gl_account);
        if ($bankLines->count() !== 1) {
            return [];
        }
        $debit = D::cmp($line['signed'], '0') < 0;
        $field = $foreign ? ($debit ? 'FCDebit' : 'FCCredit') : ($debit ? 'Debit' : 'Credit');
        $opposite = $foreign ? ($debit ? 'FCCredit' : 'FCDebit') : ($debit ? 'Credit' : 'Debit');
        $journalParts = [];
        foreach ($journal['JournalEntryLines'] as $row) {
            if ($row['AccountCode'] === $account->gl_account) {
                continue;
            }
            if (($foreign && ($row['FCCurrency'] ?? null) !== $account->currency_code)
                || (! $foreign && ! empty($row['FCCurrency']) && $row['FCCurrency'] !== $account->currency_code)) {
                return [];
            }
            try {
                if (D::cmp(D::of($row[$opposite] ?? '0', 'sap'), '0') !== 0) {
                    return [];
                }
                $journalParts[] = D::of($row[$field] ?? null, 'sap', false);
            } catch (DomainException) {
                return [];
            }
        }
        $paymentRows = $payment['PaymentInvoices'] ?? [];
        $applications = array_column($paymentRows, $foreign ? 'AppliedFC' : 'SumApplied');
        if (count($applications) !== count($paymentRows)) {
            $applications = [];
        }
        foreach ([$journalParts, $applications] as $parts) {
            if (count($parts) < 2 || count($parts) > $maxComponents) {
                continue;
            }
            try {
                $parts = array_map(fn ($amount) => D::of($amount, 'sap', false), $parts);
                if (count(array_filter($parts, fn ($part) => D::cmp($part, '0') > 0)) === count($parts)
                    && D::cmp(D::sum($parts), $line['amount']) === 0) {
                    return $parts;
                }
            } catch (DomainException) {
                // An incomplete SAP component list supplies no proof of a group.
            }
        }

        return [];
    }

    private function allocation(BankTransaction $tx, string $key, string $amount): array
    {
        return ['bank_transaction_id' => $tx->id, 'gl_key' => $key, 'amount' => $amount];
    }

    private function group(string $basis, array $allocations, bool $ambiguous): array
    {
        usort($allocations, fn ($a, $b) => [$a['bank_transaction_id'], $a['gl_key']] <=> [$b['bank_transaction_id'], $b['gl_key']]);

        return ['key' => 'group:'.app(MatchingEvidence::class)->hash($allocations),
            'basis' => $basis, 'allocations' => $allocations, 'ambiguous' => $ambiguous];
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper($value)));
    }

    private function feeText(string $value, string $format): bool
    {
        return preg_match($format, $this->normalize($value)) === 1;
    }

    private function sharedParty(string $bank, string $sap, array $stop, bool $withBreakdown = false): bool
    {
        $bankTokens = array_diff(array_unique(explode(' ', $this->normalize($bank))), $stop);
        $sapTokens = array_diff(array_unique(explode(' ', $this->normalize($sap))), $stop);
        $names = [];
        foreach ($sapTokens as $name) {
            if (strlen($name) < 4 || ! ctype_alpha($name)) {
                continue;
            }
            foreach ($bankTokens as $token) {
                // Bank statement narrative can truncate the last characters of a name.
                if ($token === $name || (strlen($token) >= 6 && strlen($name) - strlen($token) <= 3 && str_starts_with($name, $token))) {
                    $names[$name] = true;
                    break;
                }
            }
        }

        return count($names) >= 2 || ($withBreakdown && count($names) === 1);
    }
}
