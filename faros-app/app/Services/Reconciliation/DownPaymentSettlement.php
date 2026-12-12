<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** A draw reduces the original invoice at posting. Cash applied to its net balance is separate. */
class DownPaymentSettlement
{
    public function byInvoice(array $objects, array $journals, array $policy, string $currency, string $local, string $cutoff, DocumentSettlement $ledger): array
    {
        $family = $policy['invoices'];
        $advanceFamily = $policy['advances'];
        $observed = app(DownPaymentEvidence::class)->byInvoice($objects, $family, $currency, $local, $cutoff);
        $advances = array_column($objects[$advanceFamily] ?? [], null, 'DocEntry');
        $drawsByDay = [];
        foreach ($objects[$family] as $invoice) {
            foreach ($observed[(string) $invoice['DocEntry']] ?? [] as $row) {
                if ($row['drawn_on_invoice'] !== null && $row['type'] === 'request') {
                    $key = $row['source_key'];
                    $day = substr($invoice['DocDate'], 0, 10);
                    $drawsByDay[$key][$day] = D::add($drawsByDay[$key][$day] ?? '0', $row['drawn_on_invoice']);
                }
            }
        }
        $payments = [];
        foreach ($objects[$policy['payments']] as $payment) {
            foreach ($payment['PaymentInvoices'] ?? [] as $line) {
                if (in_array((string) ($line['InvoiceType'] ?? ''), $policy['advance_types'], true)) {
                    $payments[(string) ($line['DocEntry'] ?? '')][(string) $payment['DocEntry']] = $payment;
                }
            }
        }
        $economicJournals = [];
        foreach ($journals as $journal) {
            if (($journal['OriginalJournal'] ?? null) === $policy['payment_journal']) {
                $economicJournals[(string) $journal['Original']][] = $journal;
            }
        }

        $results = [];
        foreach ($objects[$family] as $invoice) {
            if (($invoice['DocCurrency'] ?? null) !== $currency || !$this->posted($invoice['DocDate'] ?? null, $cutoff)
                || !app(DocumentExposure::class)->hasDrawnAdvance($invoice)) {
                continue;
            }
            $id = (string) $invoice['DocEntry'];
            try {
                $draws = $invoice['DownPaymentsToDraw'] ?? [];
                if (!is_array($draws) || !$draws || !array_is_list($draws)) {
                    throw new DomainException('DP_DRAW_UNPROVEN');
                }
                if (!$this->active($invoice)) {
                    throw new DomainException('DP_DOCUMENT_INACTIVE');
                }
                $day = substr($invoice['DocDate'], 0, 10);
                $netField = $currency === $local ? 'AmountToDraw' : 'AmountToDrawFC';
                $headerField = $currency === $local ? 'DownPaymentAmount' : 'DownPaymentAmountFC';
                $totalField = $currency === $local ? 'DocTotal' : 'DocTotalFc';
                $journal = $this->documentJournal($invoice, $journals, [$policy['invoice_journal']], $day);
                $invoiceNet = D::of($invoice[$totalField] ?? null, 'sap', false);
                $posted = $this->accountTotals($journal, $invoice, $policy['direction'], $currency, $local, $ledger);
                if (D::cmp($posted['control'], $invoiceNet) !== 0 || !$posted['has_control']) {
                    throw new DomainException('DOCUMENT_CONTROL_TOTAL_CONFLICT');
                }
                $gross = $net = '0.0000';
                $required = $applications = [];
                foreach ($draws as $index => $draw) {
                    $evidence = $observed[$id][$index] ?? [];
                    $key = $evidence['source_key'] ?? null;
                    $advance = $advances[$key] ?? null;
                    if ($advance === null) {
                        throw new DomainException('DP_SOURCE_MISSING');
                    }
                    $applicationKey = 'down_payment:'.$key.':'.$id;
                    if (isset($applications[$applicationKey]) || !is_array($draw) || $evidence['type'] === null
                        || !$this->active($advance) || (($draw['DownPaymentType'] ?? $advance['DownPaymentType']) !== $advance['DownPaymentType'])) {
                        throw new DomainException('DP_DRAW_UNPROVEN');
                    }
                    $drawGross = $evidence['drawn_on_invoice'] ?? null;
                    if ($drawGross === null || D::cmp($drawGross, '0') <= 0) {
                        throw new DomainException('DP_CAPACITY_UNPROVEN');
                    }
                    $drawNet = D::of($draw[$netField] ?? null, 'sap', false);
                    if (D::cmp($drawNet, $drawGross) > 0) {
                        throw new DomainException('DP_DRAW_UNPROVEN');
                    }
                    if ($evidence['type'] === 'invoice') {
                        $dpJournal = $this->documentJournal($advance, $journals, $policy['advance_journals'], substr($advance['DocDate'], 0, 10));
                        $dpPosted = $this->accountTotals($dpJournal, $advance, $policy['direction'], $currency, $local, $ledger);
                        if (!$dpPosted['has_control'] || D::cmp($dpPosted['control'], $evidence['total']) !== 0
                            || D::cmp(D::sum($dpPosted['opposite']), $evidence['total']) !== 0) {
                            throw new DomainException('DP_JOURNAL_UNPROVEN');
                        }
                        $accounts = array_keys($dpPosted['opposite']);
                        $sourceJournals = [(string) $dpJournal['JdtNum']];
                    } else {
                        $throughDay = array_filter($drawsByDay[$key], fn ($date) => $date <= $day, ARRAY_FILTER_USE_KEY);
                        [$accounts, $sourceJournals] = $this->requestFunding($advance, $payments[$key] ?? [], $economicJournals, $policy, $currency, $local, $ledger, $day, D::sum($throughDay));
                    }
                    sort($accounts, SORT_STRING);
                    $group = json_encode($accounts, JSON_THROW_ON_ERROR);
                    $required[$group] = D::add($required[$group] ?? '0', $drawGross);
                    $net = D::add($net, $drawNet);
                    $gross = D::add($gross, $drawGross);
                    $applications[$applicationKey] = [
                        'key' => $applicationKey,
                        'kind' => 'down_payment',
                        'source_key' => $key,
                        'journal_id' => (string) $journal['JdtNum'],
                        'source_journal_ids' => $sourceJournals,
                        'amount' => $drawGross,
                        'date' => $day,
                    ];
                }
                if (isset($invoice[$headerField])) {
                    $header = D::of($invoice[$headerField], 'sap', false);
                    if (D::cmp($header, $net) !== 0 && D::cmp($header, $gross) !== 0) {
                        throw new DomainException('DP_DRAW_UNPROVEN');
                    }
                }
                $used = [];
                foreach ($required as $group => $amount) {
                    $release = '0.0000';
                    foreach (json_decode($group, true, flags: JSON_THROW_ON_ERROR) as $account) {
                        if (isset($used[$account])) {
                            throw new DomainException('DP_JOURNAL_UNPROVEN');
                        }
                        $used[$account] = true;
                        $release = D::add($release, $posted['same'][$account] ?? '0');
                    }
                    if (D::cmp($release, $amount) !== 0) {
                        throw new DomainException('DP_JOURNAL_UNPROVEN');
                    }
                }
                $results[$id] = ['net' => $invoiceNet, 'gross' => D::add($invoiceNet, $gross), 'drawn' => $gross, 'applications' => $applications];
            } catch (DomainException $error) {
                $results[$id] = ['reason' => $error->getMessage()];
            }
        }

        return $results;
    }

    private function requestFunding(array $advance, array $payments, array $journals, array $policy, string $currency, string $local, DocumentSettlement $ledger, string $drawDate, string $drawAmount): array
    {
        $funded = '0.0000';
        $accounts = $proof = [];
        $dates = app(ArApplicationDates::class);
        $instrument = app(PaymentInstruments::class);
        foreach ($payments as $key => $payment) {
            if (!$this->active($payment) || ($payment['CardCode'] ?? null) !== $advance['CardCode']
                || ($payment['DocCurrency'] ?? null) !== $currency || ($payment['DocType'] ?? null) !== $policy['partner_type']
                || !empty($payment['PaymentAccounts']) || !$this->posted($payment['DocDate'] ?? null, $drawDate)) {
                continue;
            }
            $amount = '0.0000';
            $seen = [];
            foreach ($payment['PaymentInvoices'] as $line) {
                $installment = (string) ($line['InstallmentId'] ?? '0');
                if (!in_array((string) ($line['InvoiceType'] ?? ''), $policy['advance_types'], true)
                    || (string) ($line['DocEntry'] ?? '') !== (string) $advance['DocEntry'] || isset($seen[$installment])
                    || $dates->date($line, $payment, $advance) > $drawDate
                    || D::cmp(D::of($line['DiscountPercent'] ?? null, 'sap'), '0')
                    || D::cmp(D::of($line['TotalDiscount'] ?? null, 'sap'), '0')) {
                    continue 2;
                }
                $seen[$installment] = true;
                $amount = D::add($amount, D::of($line[$currency === $local ? 'SumApplied' : 'AppliedFC'] ?? null, 'sap', false));
            }
            $cash = $instrument->total($payment, $currency, $local);
            $candidates = $journals[$key] ?? [];
            if ($cash === null || D::cmp($amount, $cash) !== 0 || count($candidates) !== 1) {
                continue;
            }
            $journal = $candidates[0];
            if (!$this->journalActive($journal) || substr($journal['ReferenceDate'] ?? '', 0, 10) !== substr($payment['DocDate'], 0, 10)) {
                continue;
            }
            $posting = $this->accountTotals($journal, $advance, $policy['direction'], $currency, $local, $ledger);
            if (D::cmp($posting['control'], '0') !== 0 || D::cmp(D::sum($posting['opposite']), $amount) !== 0) {
                continue;
            }
            $funded = D::add($funded, $amount);
            $accounts += $posting['opposite'];
            $proof[] = (string) $journal['JdtNum'];
        }
        if (D::cmp($funded, $drawAmount) < 0) {
            throw new DomainException('DP_REQUEST_PAYMENT_UNPROVEN');
        }

        return [array_keys($accounts), $proof];
    }

    private function accountTotals(array $journal, array $document, int $direction, string $currency, string $local, DocumentSettlement $ledger): array
    {
        $totals = ['control' => '0.0000', 'has_control' => false, 'same' => [], 'opposite' => []];
        foreach ($journal['JournalEntryLines'] ?? [] as $line) {
            $account = $line['AccountCode'] ?? '';
            if ($account === '' || !isset($line['ShortName'])) {
                throw new DomainException('DP_JOURNAL_UNPROVEN');
            }
            // A domestic nil line may have no FC denomination.
            if ($currency !== $local && empty($line['FCCurrency'])) {
                if (D::cmp(D::of($line['Debit'] ?? null, 'sap', false), '0') || D::cmp(D::of($line['Credit'] ?? null, 'sap', false), '0')) {
                    throw new DomainException('DP_JOURNAL_UNPROVEN');
                }
                $signed = '0.0000';
            } else {
                $signed = $ledger->lineSigned($line, $currency, $local);
            }
            $signed = $direction === 1 ? $signed : D::sub('0', $signed);
            if (($document['ControlAccount'] ?? null) === $account && $line['ShortName'] === $document['CardCode']) {
                $totals['has_control'] = true;
                $totals['control'] = D::add($totals['control'], $signed);
            } elseif ($line['ShortName'] === $account && D::cmp($signed, '0') !== 0) {
                $side = D::cmp($signed, '0') > 0 ? 'same' : 'opposite';
                $totals[$side][$account] = D::add($totals[$side][$account] ?? '0', D::abs($signed));
            }
        }

        return $totals;
    }

    private function documentJournal(array $document, array $journals, array $types, string $day): array
    {
        $journal = $journals[(string) ($document['TransNum'] ?? '')] ?? [];
        if (!$this->journalActive($journal) || !in_array((string) ($journal['OriginalJournal'] ?? ''), $types, true)
            || (string) ($journal['Original'] ?? '') !== (string) $document['DocEntry'] || substr($journal['ReferenceDate'] ?? '', 0, 10) !== $day) {
            throw new DomainException('DP_JOURNAL_UNPROVEN');
        }

        return $journal;
    }

    private function journalActive(array $journal): bool
    {
        return ($journal['UseAutoStorno'] ?? null) === 'tNO' && array_key_exists('StornoDate', $journal) && empty($journal['StornoDate']);
    }

    private function active(array $document): bool
    {
        return ($document['Cancelled'] ?? null) === 'tNO' && !in_array($document['CancelStatus'] ?? null, ['csYes', 'csCancellation'], true);
    }

    private function posted(mixed $date, string $cutoff): bool
    {
        $iso = is_string($date) ? substr($date, 0, 10) : '';
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);

        return $parsed && $parsed->format('Y-m-d') === $iso && $iso <= $cutoff;
    }
}
