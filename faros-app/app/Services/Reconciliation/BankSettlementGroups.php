<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Support\Decimal as D;

/** Same-day settlement proposals based on authenticated bank and SAP rows. */
class BankSettlementGroups
{
    public function proposals(BankAccount $account, array $documents, array $lines, array $bank, array $byDay, array $breakdowns): array
    {
        $policy = $documents['groupPolicy'];
        $strategies = $policy['strategies'];
        $groups = [];
        $receipts = [];
        foreach ($lines as $key => $line) {
            if ($line['relationship_proven'] && $line['currency'] === $account->currency_code
                && $line['document_type'] === 'IncomingPayments' && D::cmp($line['signed'], '0') > 0) {
                $receipts[$line['date']][$line['amount']][$key] = $line;
            }
        }

        foreach ($receipts as $day => $glByAmount) {
            $bankByAmount = array_filter(array_map(
                fn ($members) => array_values(array_filter($members, fn ($tx) => $tx->currency_code === $account->currency_code)),
                $byDay[$day][1] ?? [],
            ));
            if (($strategies['split_receipt'] ?? false) && $policy['max_components'] >= 2) {
                foreach ($glByAmount as $amount => $journals) {
                    foreach ($journals as $key => $journal) {
                        $parts = $breakdowns[$key] ?? [];
                        $sets = $parts === [] ? $this->pairs($bankByAmount, (string) $amount) : $this->components($bankByAmount, $parts);
                        foreach ($sets as $members) {
                            $legs = array_map(fn (BankTransaction $tx) => $this->leg($tx, $journal, D::of($tx->credit_amount)), $members);
                            // Inferred components have no independent SAP breakdown. They remain suggestions.
                            $verifiable = $parts !== [] && ($strategies['sap_breakdown'] ?? false)
                                && $this->sameStatement($members) && !isset($bankByAmount[$amount])
                                && !$this->hasDirectAmount($members, $glByAmount);
                            $verified = $verifiable && $this->sharedReference($members, [$journal]);
                            $groups[] = $this->group($parts === [] ? 'split_receipt' : 'receipt_components', $legs, $verified)
                                + ['can_verify_receipt_partner' => $verifiable];
                        }
                    }
                }
            }
            if (($strategies['combined_receipt'] ?? false) && $policy['max_components'] >= 2) {
                foreach ($bankByAmount as $amount => $members) {
                    foreach ($this->pairs($glByAmount, (string) $amount) as $journals) {
                        foreach ($members as $tx) {
                            $legs = array_map(fn (array $line) => $this->leg($tx, $line, $line['amount']), $journals);
                            $verified = count($members) === 1 && !isset($glByAmount[$amount])
                                && !array_intersect_key($bankByAmount, array_fill_keys(array_column($journals, 'amount'), true))
                                && $this->sharedReference([$tx], $journals);
                            $groups[] = $this->group('combined_receipt', $legs, $verified);
                        }
                    }
                }
            }
        }

        if (($strategies['card_net_review'] ?? false) && $policy['max_components'] >= 3) {
            array_push($groups, ...$this->cardNets($account, $lines, $bank, $policy['formats']));
        }

        return $groups;
    }

    /** Bound inferred alternatives. The second solution already proves competition. */
    private function pairs(array $byAmount, string $total): array
    {
        if (count($byAmount) > 250) {
            return [];
        }
        $sets = [];
        foreach ($byAmount as $amount => $items) {
            $other = D::sub($total, (string) $amount);
            if (!isset($byAmount[$other]) || D::cmp((string) $amount, $other) > 0) {
                continue;
            }
            $left = array_values(array_slice($items, 0, 2));
            $right = array_values(array_slice($byAmount[$other], 0, 2));
            foreach ($left as $i => $a) {
                foreach ($right as $j => $b) {
                    if (D::cmp((string) $amount, $other) === 0 && $i >= $j) {
                        continue;
                    }
                    $sets[] = [$a, $b];
                    if (count($sets) === 3) {
                        return $sets;
                    }
                }
            }
        }

        return $sets;
    }

    private function components(array $byAmount, array $parts): array
    {
        $members = [];
        foreach (array_count_values($parts) as $amount => $count) {
            $matching = $byAmount[$amount] ?? [];
            if (count($matching) !== $count) {
                return [];
            }
            array_push($members, ...$matching);
        }

        return [$members];
    }

    private function hasDirectAmount(array $members, array $glByAmount): bool
    {
        foreach ($members as $tx) {
            if (isset($glByAmount[D::of($tx->credit_amount)])) {
                return true;
            }
        }

        return false;
    }

    private function sharedReference(array $bank, array $gl): bool
    {
        $references = array_unique(array_map(fn ($tx) => strtoupper(trim((string) $tx->reference)), $bank));
        $reference = reset($references);
        if (!$this->sameStatement($bank) || count($references) !== 1
            || !preg_match('/^(?!0+$)[A-Z0-9][A-Z0-9.\/-]{5,}$/D', $reference)) {
            return false;
        }
        $partners = array_unique(array_column($gl, 'business_partner'));
        foreach ($gl as $line) {
            if (!in_array($reference, array_map(fn ($value) => strtoupper(trim($value)), $line['references']), true)) {
                return false;
            }
        }

        return count($gl) === 1 || (count($partners) === 1 && !empty(reset($partners)));
    }

    private function sameStatement(array $bank): bool
    {
        $statements = array_unique(array_map(fn ($tx) => $tx->approved_statement_snapshot_id, $bank));

        return count($statements) === 1 && reset($statements) !== null;
    }

    private function cardNets(BankAccount $account, array $lines, array $bank, array $formats): array
    {
        $cards = [];
        foreach ($lines as $line) {
            $memo = trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper($line['description'])));
            if (!$line['relationship_proven'] || $line['currency'] !== $account->currency_code
                || !preg_match($formats['card'], $memo, $card, PREG_UNMATCHED_AS_NULL)) {
                continue;
            }
            $issuer = $card['issuerFirst'] ?? $card['issuerSecond'] ?? null;
            $suffix = $card['lastFourSecond'] ?? $card['lastFourFirst'] ?? null;
            if ($issuer === null || $suffix === null) {
                continue;
            }
            $cards[$line['date']][$issuer][$suffix][] = $line;
        }
        $groups = [];
        foreach ($bank as $tx) {
            if ($tx->currency_code !== $account->currency_code || D::cmp($tx->debit_amount, '0') <= 0 || D::cmp($tx->credit_amount, '0') !== 0) {
                continue;
            }
            $memo = strtoupper((string) $tx->description);
            foreach ($cards[$tx->transaction_date] ?? [] as $issuer => $byCard) {
                if (!preg_match('/\b'.preg_quote($issuer, '/').'\b/', $memo)) {
                    continue;
                }
                foreach ($byCard as $suffix => $journals) {
                    if (count($journals) !== 3 || count(array_filter($journals, fn ($l) => D::cmp($l['signed'], '0') > 0)) !== 1) {
                        continue;
                    }
                    $fees = array_filter($journals, fn ($l) => D::cmp($l['signed'], '0') < 0
                        && preg_match($formats['card_fee'], preg_replace('/[^A-Z0-9]+/', ' ', strtoupper($l['description']))));
                    $net = D::sum(array_column($journals, 'signed'));
                    if (count($fees) !== 1 || D::cmp($net, D::sub('0', $tx->debit_amount)) !== 0) {
                        continue;
                    }
                    $legs = array_map(fn ($line) => $this->leg($tx, $line, $line['amount']) + ['signed_amount' => $line['signed']], $journals);
                    $groups[] = $this->group('card_net_review', $legs, false) + [
                        'bank_net' => $net,
                        'card_fee_proof' => ['issuer' => $issuer, 'last_four' => (string) $suffix, 'fee_journal' => reset($fees)['key']],
                    ];
                }
            }
        }

        return $groups;
    }

    private function leg(BankTransaction $tx, array $line, string $amount): array
    {
        return ['bank_transaction_id' => $tx->id, 'gl_key' => $line['key'], 'amount' => $amount];
    }

    private function group(string $basis, array $legs, bool $verified): array
    {
        usort($legs, fn ($a, $b) => [$a['bank_transaction_id'], $a['gl_key']] <=> [$b['bank_transaction_id'], $b['gl_key']]);

        $group = [
            'key' => 'group:'.app(MatchingEvidence::class)->hash($legs),
            'basis' => $basis,
            'allocations' => $legs,
            'ambiguous' => false,
            'advisory' => !$verified,
        ];
        if ($verified) {
            $group['settlement_evidence'] = 'shared_reference';
        }

        return $group;
    }
}
