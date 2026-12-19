<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\ReconciliationSnapshot;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Str;

/** Immutable source applications only. FAROS approval never creates SAP settlement evidence. */
abstract class DocumentSettlement
{
    private array $economicIndex = [];

    abstract protected function policy(): array;

    protected function paymentLinkDate(array $line, array $payment, ?array $invoice = null): string
    {
        return $this->date($line['LinkDate'] ?? null);
    }

    protected function paymentCapacityInScope(array $line, array $invoices): bool { return true; }

    protected function validatePaymentTotal(array $payment, string $sum, ?string $capacity): void {}

    protected function paymentWithholdingProofs(array $payments, array $invoices, array $journals, string $currency, string $local, string $cutoff): array
    {
        return [];
    }

    public function paymentAllocationCapacity(array $payment, ?string $cash, string $currency, string $lc, array $journals): ?string
    {
        return $cash;
    }

    public function requiredObjects(): array
    {
        $p = $this->policy();

        return [$p['invoices'], $p['payments'], $p['credits'], 'JournalEntries', 'ChartOfAccounts'];
    }

    public function prepare(string $snapshotId, string $cutoff, string $currency, string $control, #[\SensitiveParameter] ?string $bp = null): array
    {
        // Release a previous control-account analysis before allocating the next verified view.
        $this->economicIndex = [];
        $p = $this->policy();
        $e = app(SnapshotEvidence::class)->readFinancial($snapshotId, $this->requiredObjects(), $cutoff);

        return $this->previewVerified($e, $cutoff, $currency, $control, $bp);
    }

    /** @internal Read-only controller preview, using its freshly verified evidence.
     * Financial workflow mutations always call prepare() and independently re-read evidence. */
    public function previewVerified(array $e, string $cutoff, string $currency, string $control, #[\SensitiveParameter] ?string $bp = null, bool $isolatePaymentConflicts = false, ?array $paymentInvoices = null): array
    {
        $this->economicIndex = [];
        $snapshotId = $e['snapshot']->id;
        $p = $this->policy();
        $objects = $e['objects'];
        foreach ([$p['invoices'], $p['payments'], $p['credits'], 'JournalEntries'] as $type) {
            if (count($objects[$type]) > 10000) {
                throw new DomainException('SETTLEMENT_DOCUMENT_LIMIT');
            }
        }$lineCount = 0;
        foreach (['JournalEntries' => 'JournalEntryLines', $p['payments'] => 'PaymentInvoices', $p['credits'] => 'DocumentLines', 'InternalReconciliations' => 'InternalReconciliationRows'] as $type => $field) {
            foreach ($objects[$type] ?? [] as $doc) {
                $lineCount += count($doc[$field] ?? []);
                if ($lineCount > 50000) {
                    throw new DomainException('SETTLEMENT_LINE_LIMIT');
                }
            }
        }$lc = app(SapLocalCurrency::class)->resolve($e['source']);
        if (! is_string($lc) || ! preg_match('/^[A-Z]{3}$/D', $lc)) {
            throw new DomainException('SETTLEMENT_LOCAL_CURRENCY_REQUIRED');
        }
        $coa = collect($objects['ChartOfAccounts'])->firstWhere('Code', $control);
        $accountCurrency = $coa['AcctCurrency'] ?? $coa['Currency'] ?? null;
        $currencyConflict = isset($coa['AcctCurrency'], $coa['Currency']) && $coa['AcctCurrency'] !== $coa['Currency'];
        if (! $coa || $currencyConflict || ! in_array($accountCurrency, [$currency, '##'], true)) {
            throw new DomainException('SETTLEMENT_CONTROL_CURRENCY');
        }
        $journals = [];
        $this->economicIndex = [];
        foreach ($objects['JournalEntries'] as $je) {
            $journals[(string) $je['JdtNum']] = $je;
            if (isset($je['OriginalJournal'],$je['Original'])) {
                $this->economicIndex[$je['OriginalJournal'].':'.$je['Original']][] = $je;
            }
        }
        $advances = array_column($objects[$p['advances']] ?? [], null, 'DocEntry');
        $advanceSettlements = app(DownPaymentSettlement::class)->byInvoice($objects, $journals, $p, $currency, $lc, $cutoff, $this);
        $invoices = [];
        $invoiceRows = [];
        $applications = [];
        $exposure = app(DocumentExposure::class);
        foreach ($objects[$p['invoices']] as $invoice) {
            if (($invoice['DocCurrency'] ?? null) !== $currency || $bp !== null && ($invoice['CardCode'] ?? null) !== $bp || $this->date($invoice['DocDate'] ?? null) > $cutoff) {
                continue;
            }
            if (isset($invoice['ControlAccount']) && $invoice['ControlAccount'] !== $control) {
                continue;
            }
            $id = (string) $invoice['DocEntry'];
            $invoices[$id] = $invoice;
            $reversal = ($invoice['CancelStatus'] ?? null) === 'csCancellation';
            $reasons = ($invoice['Cancelled'] ?? null) !== 'tNO' || $exposure->isCanceled($invoice)
                ? ['CANCELLATION_ASOF_UNPROVEN'] : [];
            $total = null;
            $due = null;
            $advance = $advanceSettlements[$id] ?? null;
            $controlTotal = null;
            $invoiceReading = null;
            try {
                if ($advance === null) {
                    $controlTotal = $this->docAmount($invoice, $currency, $lc);
                    $total = $controlTotal;
                }
                $sourceDue = $this->date($invoice['DocDueDate'] ?? null);
                $update = $invoice['UpdateDate'] ?? null;
                $due = is_string($update) && $this->date($update) <= $cutoff ? $sourceDue : null;
                if (isset($advance['reason'])) {
                    throw new DomainException($advance['reason']);
                }
                $controlTotal = $advance['net'] ?? $controlTotal;
                $total = $advance['gross'] ?? $controlTotal;
                if (($invoice['ControlAccount'] ?? null) !== $control || ! is_string($invoice['CardCode'] ?? null) || $invoice['CardCode'] === '') {
                    $reasons[] = 'INVOICE_MASTER_INCOMPLETE';
                }
                if ($advance === null && !$reversal) {
                    $this->documentJournal($invoice, $journals, $p['invoice_journal'], $control, $currency, $lc, $p['direction'], $controlTotal, $invoiceReading);
                } elseif (isset($advance['applications']) && !$reasons) {
                    $applications[$id] = $advance['applications'];
                }
            } catch (DomainException $ex) {
                $reasons[] = $ex->getMessage();
            }
            $invoiceRows[$id] = ['invoice_key' => $id, 'card_code' => $invoice['CardCode'] ?? '', 'currency' => $currency, 'posting_date' => $this->date($invoice['DocDate'] ?? null), 'due_date' => $due, 'document_total' => $total, 'known_applied' => '0.0000', 'residual_upper_bound' => $total, 'open_amount' => null, 'status' => 'unknown', 'aging_bucket' => $due ? $this->aging($due, $cutoff) : 'unknown', 'reasons' => $reasons, 'applications' => []];
            $invoiceRows[$id]['reading_conflicts'] = $invoiceReading ? [$invoiceReading] : [];
            if (isset($advance['reason'])) {
                $invoiceRows[$id]['exposure_basis'] = 'UNVERIFIED_DRAWN_DOWNPAYMENT';
                try { $invoiceRows[$id]['source_document_net_total'] = $this->docAmount($invoice, $currency, $lc); }
                catch (DomainException) { $invoiceRows[$id]['source_document_net_total'] = null; }
            } elseif ($advance !== null) {
                $invoiceRows[$id]['exposure_basis'] = 'GROSS_WITH_VERIFIED_DOWN_PAYMENT';
                $invoiceRows[$id]['source_document_net_total'] = $controlTotal;
            }
        }
        if (count($invoices) > 10000) {
            throw new DomainException('SETTLEMENT_DOCUMENT_LIMIT');
        }
        $payments = [];
        $paymentViews = [];
        $credits = [];
        $creditViews = [];
        $paymentCapacity = [];
        $creditCapacity = [];
        $withholding = $this->paymentWithholdingProofs(
            $objects[$p['payments']], $paymentInvoices ?? $objects[$p['invoices']], $this->economicIndex, $currency, $lc, $cutoff,
        );
        foreach ($objects[$p['payments']] as $payment) {
            $paymentId = (string) $payment['DocEntry'];
            $payments[$paymentId] = $payment;
            if (($payment['DocCurrency'] ?? null) !== $currency || $bp !== null && ($payment['CardCode'] ?? null) !== $bp) {
                continue;
            }
            $date = $this->date($payment['DocDate'] ?? null);
            if ($date > $cutoff) {
                continue;
            }$sum = $appliedCash = '0.0000';
            $viewLinks = [];
            $lineSeen = [];
            $paymentKnown = ($payment['Cancelled'] ?? null) === 'tNO';
            $globalSum = '0.0000';
            $nativeSum = '0.0000';
            $withholdingLines = $withholding[$paymentId] ?? [];
            $withholdingRejected = array_key_exists($paymentId, $withholding) && $withholding[$paymentId] === null;
            $globalComplete = ! $withholdingRejected;
            $globalSeen = [];
            $nativeFailure = null;
            foreach ($payment['PaymentInvoices'] ?? [] as $position => $sourceLine) {
                try {
                    $type = (string) ($sourceLine['InvoiceType'] ?? '');
                    $isAdvance = in_array($type, $p['advance_types'], true);
                    if (!$isAdvance && !in_array($type, [$p['invoice_type'], $p['invoice_enum']], true)) {
                        throw new DomainException('PAYMENT_TOTAL_COVERAGE_UNPROVEN');
                    }
                    $target = (string) ($sourceLine['DocEntry'] ?? '');
                    $identity = ($isAdvance ? 'dp:' : 'invoice:').$target.':'.(string) ($sourceLine['InstallmentId'] ?? 0);
                    if (isset($globalSeen[$identity])) {
                        throw new DomainException('SETTLEMENT_DUPLICATE_APPLICATION');
                    }$globalSeen[$identity] = true;
                    $lineProof = $withholdingLines[$position] ?? null;
                    if (($lineProof['date'] ?? $this->paymentLinkDate($sourceLine, $payment, ($isAdvance ? $advances[$target] ?? null : $invoices[$target] ?? null))) > $cutoff) {
                        continue;
                    }$lineAmount = D::of($sourceLine[$currency === $lc ? 'SumApplied' : 'AppliedFC'] ?? null, 'sap', false);
                    $nativeSum = D::add($nativeSum, $lineAmount);
                    if (!$isAdvance && $this->paymentCapacityInScope($sourceLine, $invoices)) {
                        $globalSum = D::add($globalSum, $lineProof['amount'] ?? $lineAmount);
                    }
                } catch (DomainException $ex) {
                    if ($ex->getMessage() === 'SETTLEMENT_DUPLICATE_APPLICATION' && !$isolatePaymentConflicts) {
                        throw $ex;
                    }
                    if ($ex->getMessage() === 'SETTLEMENT_DUPLICATE_APPLICATION') $nativeFailure = $ex->getMessage();
                    $globalComplete = false;
                }
            }
            $globalCapacity = null;
            $nativeFailure = $withholdingRejected ? 'PAYMENT_WITHHOLDING_UNPROVEN' : null;
            $cash = $this->paymentCash($payment, $currency, $lc);
            $allocationCapacity = $this->paymentAllocationCapacity($payment, $cash, $currency, $lc, $this->economicIndex[$p['payment_journal'].':'.$paymentId] ?? []);
            if ($globalComplete) {
                try { $this->validatePaymentTotal($payment, $nativeSum, $allocationCapacity); }
                catch (DomainException $ex) { $nativeFailure = $ex->getMessage(); $globalComplete = false; }
            }
            try {
                $globalCapacity = $this->economicJournal($payment, $journals, $p['payment_journal'], $control, $currency, $lc, -$p['direction']);
            } catch (DomainException) {
                $globalComplete = false;
            }
            if (!$nativeFailure && $globalCapacity && D::cmp($globalSum, $globalCapacity['amount']) > 0) {
                if (!$isolatePaymentConflicts) throw new DomainException('SETTLEMENT_PAYMENT_CAPACITY');
                $nativeFailure = 'SETTLEMENT_PAYMENT_CAPACITY';
                $globalComplete = $paymentKnown = false;
            }
            $paymentKnown = $paymentKnown && $globalComplete;
            foreach ($payment['PaymentInvoices'] ?? [] as $position => $line) {
                if (! in_array((string) ($line['InvoiceType'] ?? ''), [$p['invoice_type'], $p['invoice_enum']], true)) {
                    $paymentKnown = false;

                    continue;
                }
                $id = (string) ($line['DocEntry'] ?? '');
                if (! isset($invoices[$id])) {
                    $paymentKnown = false;

                    continue;
                }$invoice = $invoices[$id];
                try {
                    if (! $globalComplete) {
                        throw new DomainException($nativeFailure ?? 'PAYMENT_TOTAL_COVERAGE_UNPROVEN');
                    }
                    if (($payment['Cancelled'] ?? null) !== 'tNO') {
                        throw new DomainException('PAYMENT_CANCELLATION_ASOF_UNPROVEN');
                    }
                    if (($payment['CardCode'] ?? null) !== ($invoice['CardCode'] ?? null)) {
                        throw new DomainException('PAYMENT_BP_MISMATCH');
                    }
                    $lineProof = $withholdingLines[$position] ?? null;
                    $linkDate = $lineProof['date'] ?? $this->paymentLinkDate($line, $payment, $invoice);
                    if ($linkDate < $date) {
                        throw new DomainException('PAYMENT_LINK_DATE_CONFLICT');
                    }if ($linkDate > $cutoff) {
                        continue;
                    }
                    if (! array_key_exists('DiscountPercent', $line) || ! array_key_exists('TotalDiscount', $line) || D::cmp(D::of($line['DiscountPercent'], 'sap'), '0') || D::cmp(D::of($line['TotalDiscount'], 'sap'), '0')) {
                        throw new DomainException('PAYMENT_DISCOUNT_UNSUPPORTED');
                    }
                    if ($lineProof === null && D::cmp(D::of($invoice['WTApplied'] ?? null, 'sap'), '0') !== 0) {
                        throw new DomainException('PAYMENT_WITHHOLDING_UNSUPPORTED');
                    }
                    $cashAmount = D::of($line[$currency === $lc ? 'SumApplied' : 'AppliedFC'] ?? null, 'sap', false);
                    $amount = $lineProof['amount'] ?? $cashAmount;
                    if (D::cmp($amount, '0') <= 0) {
                        continue;
                    }
                    $lineId = $line['LineNum'] ?? $position;
                    $identity = $id.':'.(string) ($line['InstallmentId'] ?? 0);
                    if (isset($lineSeen[$identity])) {
                        throw new DomainException('SETTLEMENT_DUPLICATE_APPLICATION');
                    }$lineSeen[$identity] = true;
                    $capacity = $paymentCapacity[$paymentId] ??= $this->economicJournal($payment, $journals, $p['payment_journal'], $control, $currency, $lc, -$p['direction']);
                    $nextSum = D::add($sum, $amount);
                    if (D::cmp($nextSum, $capacity['amount']) > 0) {
                        throw new DomainException('SETTLEMENT_PAYMENT_CAPACITY');
                    }
                    $sum = $nextSum;
                    $appliedCash = D::add($appliedCash, $cashAmount);
                    $key = 'payment:'.$paymentId.':'.$id.':'.$lineId;
                    $components = $lineProof !== null && D::cmp($lineProof['withholding_amount'], '0') > 0
                        ? ['cash_amount' => $cashAmount, 'withholding_amount' => $lineProof['withholding_amount']] : [];
                    $this->apply($applications, $id, $key, $amount, $linkDate, 'payment', $paymentId, $capacity['journal_id'], $components);
                    $viewLinks[] = ['invoice_key' => $id, 'amount' => $amount, 'date' => $linkDate, 'key' => $key];
                } catch (DomainException $ex) {
                    $paymentKnown = false;
                    if (str_starts_with($ex->getMessage(), 'SETTLEMENT_DUPLICATE') || $ex->getMessage() === 'SETTLEMENT_PAYMENT_CAPACITY') {
                        if (!$isolatePaymentConflicts) throw $ex;
                        // Analysis retains the fault on every linked target, without
                        // publishing partial capacity from this invalid payment.
                        foreach ($payment['PaymentInvoices'] ?? [] as $target) {
                            $targetId = (string) ($target['DocEntry'] ?? '');
                            if (isset($invoiceRows[$targetId])) {
                                $invoiceRows[$targetId]['reasons'][] = $ex->getMessage();
                                $invoiceRows[$targetId]['reading_conflicts']['payment:'.$paymentId] = ['kind'=>'PAYMENT_CAPACITY','source_key'=>$paymentId,'reason'=>$ex->getMessage(),'allocated_in_control'=>$globalSum,'journal_capacity'=>$globalCapacity['amount']??null,'native_applied'=>$nativeSum,'native_total'=>$this->paymentCash($payment,$currency,$lc)];
                            }
                        }
                        foreach ($applications as &$targetApplications) {
                            $targetApplications = array_filter($targetApplications, fn ($a) => $a['kind'] !== 'payment' || $a['source_key'] !== $paymentId);
                        }
                        unset($targetApplications);
                        $sum = $appliedCash = '0.0000'; $viewLinks = [];
                        $globalComplete = false; $nativeFailure = $ex->getMessage();
                    }$invoiceRows[$id]['reasons'][] = $ex->getMessage();
                }
            }
            $paymentViews[] = ['source_key' => $paymentId, 'card_code' => $payment['CardCode'] ?? '', 'date' => $date, 'currency' => $currency, 'source_active' => ($payment['Cancelled'] ?? null) === 'tNO', 'cash_total' => $cash, 'known_applied' => $appliedCash, 'unapplied' => $paymentKnown && $allocationCapacity !== null && D::cmp($allocationCapacity, $appliedCash) >= 0 ? D::sub($allocationCapacity, $appliedCash) : null, 'links' => $viewLinks];
        }
        foreach ($objects[$p['credits']] as $credit) {
            $cid = (string) $credit['DocEntry'];
            $credits[$cid] = $credit;
            if (($credit['DocCurrency'] ?? null) !== $currency || $bp !== null && ($credit['CardCode'] ?? null) !== $bp) {
                continue;
            }$date = $this->date($credit['DocDate'] ?? null);
            if ($date > $cutoff) {
                continue;
            }
            $targets = [];
            foreach ($credit['DocumentLines'] ?? [] as $line) {
                if ((string) ($line['BaseType'] ?? '') === $p['invoice_type'] && isset($invoices[(string) ($line['BaseEntry'] ?? '')])) {
                    $targets[] = (string) $line['BaseEntry'];
                }
            }$targets = array_values(array_unique($targets));
            $amount = null;
            $reason = null;
            try {
                if (count($targets) !== 1 || count($credit['DocumentLines'] ?? []) === 0) {
                    throw new DomainException('CREDIT_BASE_LINK_AMBIGUOUS');
                }$id = $targets[0];
                foreach ($credit['DocumentLines'] as $line) {
                    if ((string) ($line['BaseType'] ?? '') !== $p['invoice_type'] || (string) ($line['BaseEntry'] ?? '') !== $id) {
                        throw new DomainException('CREDIT_BASE_LINK_AMBIGUOUS');
                    }
                }
                if (($credit['CardCode'] ?? null) !== $invoices[$id]['CardCode']) {
                    throw new DomainException('CREDIT_BP_MISMATCH');
                }if (($credit['Cancelled'] ?? null) !== 'tNO') {
                    throw new DomainException('CREDIT_CANCELLATION_ASOF_UNPROVEN');
                }$amount = $this->docAmount($credit, $currency, $lc);
                $creditCapacity[$cid] = $this->documentJournal($credit, $journals, $p['credit_journal'], $control, $currency, $lc, -$p['direction'], $amount);
                $advance = $advanceSettlements[$id] ?? null;
                // The verified draw left no control balance for a later base-linked credit to settle.
                $closedByAdvance = isset($advance['net'])
                    && D::cmp($advance['net'], '0') === 0
                    && ($invoices[$id]['DocumentStatus'] ?? null) === 'bost_Close'
                    && $date > $invoiceRows[$id]['posting_date'];
                if (!$closedByAdvance) {
                    $this->apply($applications, $id, 'credit:'.$cid.':'.$id, $amount, $date, 'credit', $cid, $creditCapacity[$cid]['journal_id']);
                }
            } catch (DomainException $ex) {
                $reason = $ex->getMessage();
                foreach ($targets as $id) {
                    $invoiceRows[$id]['reasons'][] = $reason;
                }
            }
            $creditViews[] = ['source_key' => $cid, 'card_code' => $credit['CardCode'] ?? '', 'date' => $date, 'currency' => $currency, 'amount' => $amount, 'targets' => $targets, 'reason' => $reason];
        }
        $irWarnings = [];
        $manualUsed = [];
        $autoUsed = [];
        $irSeen = [];
        foreach ($objects['InternalReconciliations'] ?? [] as $ir) {
            $rid = (string) $ir['ReconNum'];
            if (isset($irSeen[$rid])) {
                throw new DomainException('SETTLEMENT_DUPLICATE_RECONCILIATION');
            }$irSeen[$rid] = true;
            $date = $this->date($ir['ReconDate'] ?? null);
            if ($date > $cutoff) {
                continue;
            }
            $rows = $ir['InternalReconciliationRows'] ?? [];
            $targets = [];
            foreach ($rows as $row) {
                if ((string) ($row['SrcObjTyp'] ?? '') === $p['invoice_type'] && isset($invoices[(string) ($row['SrcObjAbs'] ?? '')])) {
                    $targets[] = (string) $row['SrcObjAbs'];
                }
            }$targets = array_values(array_unique($targets));
            if (! $targets) {
                continue;
            }
            try {
                if (! array_key_exists('CancelAbs', $ir) || (string) $ir['CancelAbs'] !== '0') {
                    throw new DomainException('IR_CANCELLATION_ASOF_UNPROVEN');
                }if ($currency !== $lc) {
                    throw new DomainException('IR_FOREIGN_CURRENCY_UNSUPPORTED');
                }
                if (count($rows) !== 2 || count($targets) !== 1) {
                    throw new DomainException('IR_MULTI_RELATION_AMBIGUOUS');
                }$id = $targets[0];
                $invoice = $invoices[$id];
                $invoiceRow = collect($rows)->first(fn ($r) => (string) ($r['SrcObjTyp'] ?? '') === $p['invoice_type']);
                $counter = collect($rows)->first(fn ($r) => (string) ($r['SrcObjTyp'] ?? '') !== $p['invoice_type']);
                if (! $invoiceRow || ! $counter) {
                    throw new DomainException('IR_COUNTERPART_MISSING');
                }$amount = D::of($invoiceRow['ReconcileAmount'] ?? null, 'sap', false);
                if (D::cmp($amount, '0') <= 0 || D::cmp($amount, D::of($counter['ReconcileAmount'] ?? null, 'sap', false))) {
                    throw new DomainException('IR_AMOUNT_CONFLICT');
                }
                foreach ([$invoiceRow, $counter] as $row) {
                    if (($row['ShortName'] ?? null) !== $invoice['CardCode'] || D::cmp(D::of($row['CashDiscount'] ?? null, 'sap'), '0')) {
                        throw new DomainException('IR_BP_DISCOUNT_UNPROVEN');
                    }
                }
                if ((string) ($invoiceRow['TransId'] ?? '') !== (string) ($invoice['TransNum'] ?? '') || ($invoiceRow['CreditOrDebit'] ?? null) !== ($p['direction'] === 1 ? 'codDebit' : 'codCredit') || ($counter['CreditOrDebit'] ?? null) !== ($p['direction'] === 1 ? 'codCredit' : 'codDebit')) {
                    throw new DomainException('IR_DIRECTION_DOCUMENT_CONFLICT');
                }
                $this->journalRow($journals, (string) $invoiceRow['TransId'], (int) ($invoiceRow['TransRowId'] ?? -1), $control, $invoice['CardCode'], $currency, $lc, $p['direction'], $amount, $date);
                $cid = (string) ($counter['SrcObjAbs'] ?? '');
                $type = (string) ($counter['SrcObjTyp'] ?? '');
                if ($type === $p['payment_type'] || $type === $p['credit_type']) {
                    $kind = $type === $p['payment_type'] ? 'payment' : 'credit';
                    $known = [];
                    foreach ($applications[$id] ?? [] as $event) {
                        if ($event['kind'] === $kind && $event['source_key'] === $cid) {
                            $known[] = $event;
                        }
                    }
                    $knownSum = D::sum(array_column($known, 'amount'));
                    $sameJe = $known && count(array_filter($known, fn ($v) => $v['journal_id'] !== (string) ($counter['TransId'] ?? '') || $v['date'] > $date)) === 0;
                    $autoKey = $id.':'.$kind.':'.$cid;
                    $autoUsed[$autoKey] = D::add($autoUsed[$autoKey] ?? '0', $amount);
                    if (D::cmp($autoUsed[$autoKey], $knownSum) > 0) {
                        throw new DomainException('SETTLEMENT_IR_DUPLICATE_CAPACITY');
                    }if (! $sameJe || D::cmp($knownSum, $amount) < 0) {
                        throw new DomainException('IR_APPLICATION_LINK_UNPROVEN');
                    }$this->journalRow($journals, (string) $counter['TransId'], (int) ($counter['TransRowId'] ?? -1), $control, $invoice['CardCode'], $currency, $lc, -$p['direction'], $amount, $date);
                    $irWarnings[] = ['recon_key' => $rid, 'invoice_key' => $id, 'reason' => 'IR_DUPLICATE_ECONOMIC_APPLICATION'];
                } elseif ($type === '30') {
                    $je = $journals[(string) ($counter['TransId'] ?? '')] ?? throw new DomainException('IR_JOURNAL_MISSING');
                    if (($je['OriginalJournal'] ?? null) !== 'ttJournalEntry' || (string) ($counter['SrcObjAbs'] ?? '') !== (string) $je['JdtNum'] || ($je['UseAutoStorno'] ?? null) !== 'tNO' || ! empty($je['StornoDate'])) {
                        throw new DomainException('IR_MANUAL_OR_REVERSAL_UNPROVEN');
                    }
                    $capacity = $this->journalRow($journals, (string) $counter['TransId'], (int) ($counter['TransRowId'] ?? -1), $control, $invoice['CardCode'], $currency, $lc, -$p['direction'], $amount, $date);
                    $key = $counter['TransId'].':'.$counter['TransRowId'];
                    $manualUsed[$key] = D::add($manualUsed[$key] ?? '0', $amount);
                    if (D::cmp($manualUsed[$key], $capacity['amount']) > 0) {
                        throw new DomainException('SETTLEMENT_MANUAL_CAPACITY');
                    }$this->apply($applications, $id, 'ir:'.$rid.':'.$key, $amount, $date, 'manual_ir', $rid, (string) $counter['TransId']);
                } else {
                    throw new DomainException('IR_OBJECT_UNSUPPORTED');
                }
            } catch (DomainException $ex) {
                if (str_starts_with($ex->getMessage(), 'SETTLEMENT_')) {
                    throw $ex;
                }foreach ($targets as $id) {
                    $invoiceRows[$id]['reasons'][] = $ex->getMessage();
                }$irWarnings[] = ['recon_key' => $rid, 'reason' => $ex->getMessage()];
            }
        }
        $coverage = $e['coverage'];
        $history = ($coverage['journal_collection_checked'] ?? false) === true && (($coverage['first_journal_date'] ?? null) === null || $e['snapshot']->period_start <= $coverage['first_journal_date']);
        $capacity = [];
        foreach ($invoiceRows as $id => $row) {
            $card = $row['card_code'];
            $capacity[$card] ??= ['debit' => '0.0000', 'credit' => '0.0000', 'total' => '0.0000', 'applied' => '0.0000', 'valid' => true];
            $capacity[$card]['total'] = D::add($capacity[$card]['total'], $row['source_document_net_total'] ?? $row['document_total'] ?? '0');
            $controlApplications = array_filter($applications[$id] ?? [], fn ($event) => $event['kind'] !== 'down_payment');
            $capacity[$card]['applied'] = D::add($capacity[$card]['applied'], D::sum(array_column($controlApplications, 'amount')));
            if ($row['reasons'] || $row['document_total'] === null) {
                $capacity[$card]['valid'] = false;
            }
        }
        foreach ($journals as $je) {
            if ($this->date($je['ReferenceDate'] ?? null) > $cutoff) {
                continue;
            }foreach ($je['JournalEntryLines'] ?? [] as $line) {
                $card = $line['ShortName'] ?? '';
                if (($line['AccountCode'] ?? null) !== $control || ! isset($capacity[$card])) {
                    continue;
                }try {
                    $value = $this->lineSigned($line, $currency, $lc);
                    if ($p['direction'] !== 1) {
                        $value = D::sub('0', $value);
                    }$field = D::cmp($value, '0') >= 0 ? 'debit' : 'credit';
                    $capacity[$card][$field] = D::add($capacity[$card][$field], D::abs($value));
                } catch (DomainException) {
                    $capacity[$card]['valid'] = false;
                }
            }
        }
        $total = $applied = $residual = '0.0000';
        $amountsComplete = true;
        $knownOpen = '0.0000';
        $unknown = 0;
        $settled = 0;
        $aging = [];
        foreach ($invoiceRows as $id => &$row) {
            $events = array_values($applications[$id] ?? []);
            usort($events, fn ($a, $b) => strcmp($a['key'], $b['key']));
            $row['applications'] = $events;
            $row['known_applied'] = D::sum(array_column($events, 'amount'));
            if ($row['document_total'] !== null) {
                $row['residual_upper_bound'] = D::sub($row['document_total'], $row['known_applied']);
                if (D::cmp($row['residual_upper_bound'], '0') < 0) {
                    if (!$isolatePaymentConflicts) throw new DomainException('SETTLEMENT_OVERAPPLIED');
                    $row['reasons'][] = 'SETTLEMENT_OVERAPPLIED';
                    $row['reading_conflicts'][] = ['kind'=>'INVOICE_OVERAPPLIED','source_key'=>$row['invoice_key'],'document_total'=>$row['document_total'],'applied'=>$row['known_applied']];
                    $row['residual_upper_bound'] = null;
                    $amountsComplete = false;
                }$total = D::add($total, $row['document_total']);
                if ($row['residual_upper_bound'] !== null) $residual = D::add($residual, $row['residual_upper_bound']);
            } else {
                $amountsComplete = false;
            }
            $applied = D::add($applied, $row['known_applied']);
            $row['reasons'] = array_values(array_unique($row['reasons']));
            sort($row['reasons']);
            $cap = $capacity[$row['card_code']];
            $proof = $history && $cap['valid'] && D::cmp($cap['debit'], $cap['total']) === 0 && D::cmp($cap['credit'], $cap['applied']) === 0;
            $row['ledger_capacity_complete'] = $proof;
            if (! $row['reasons'] && $row['document_total'] !== null && (D::cmp($row['residual_upper_bound'], '0') === 0 || $proof)) {
                $row['open_amount'] = $row['residual_upper_bound'];
                $knownOpen = D::add($knownOpen, $row['open_amount']);
                if (D::cmp($row['open_amount'], '0') === 0) {
                    $row['status'] = 'settled_evidenced';
                    $settled++;
                } else {
                    $row['status'] = D::cmp($row['known_applied'], '0') > 0 ? 'partially_settled' : 'open_evidenced';
                }
            } else {
                $row['status'] = $row['known_applied'] !== '0.0000' ? 'partial_evidence' : 'unknown';
                $row['reasons'][] = 'IR_COVERAGE_NOT_EXHAUSTIVE';
                $unknown++;
            }
            $bucket = $row['aging_bucket'];
            if ($row['residual_upper_bound'] === null || array_key_exists($bucket, $aging) && $aging[$bucket] === null) {
                $aging[$bucket] = null;
            } else {
                $aging[$bucket] = D::add($aging[$bucket] ?? '0', $row['residual_upper_bound']);
            }
        }unset($row);
        ksort($invoiceRows);
        ksort($aging);
        $gl = '0.0000';
        $glProblem = false;
        foreach ($journals as $je) {
            if ($this->date($je['ReferenceDate'] ?? null) > $cutoff) {
                continue;
            }foreach ($je['JournalEntryLines'] ?? [] as $line) {
                if (($line['AccountCode'] ?? null) !== $control || $bp !== null && ($line['ShortName'] ?? null) !== $bp) {
                    continue;
                }try {
                    $signed = $this->lineSigned($line, $currency, $lc);
                    $gl = D::add($gl, $p['direction'] === 1 ? $signed : D::sub('0', $signed));
                } catch (DomainException) {
                    $glProblem = true;
                }
            }
        }
        $complete = $history && ! $unknown && ! $glProblem;
        $open = $unknown ? null : $knownOpen;

        return ['kind' => 'document_review', 'module' => $p['module'], 'company_ids' => [$e['snapshot']->company_id], 'snapshot_id' => $snapshotId, 'cutoff' => $cutoff, 'currency' => $currency, 'control_account' => $control, 'card_code' => $bp, 'rows' => array_values($invoiceRows), 'payments' => $paymentViews, 'credits' => $creditViews, 'internal_reconciliations' => $irWarnings, 'summary' => ['documents' => count($invoiceRows), 'settled_evidenced' => $settled, 'unknown' => $unknown, 'document_total' => $amountsComplete ? $total : null, 'known_applied' => $applied, 'residual_upper_bound' => $amountsComplete ? $residual : null, 'open_amount' => $open, 'aging_upper_bounds' => $aging], 'gl' => ['history_complete' => $history, 'subledger_complete' => ! $unknown, 'gl_balance' => $history && ! $glProblem ? $gl : null, 'subledger_open' => $open, 'difference' => $complete ? D::sub($open, $gl) : null, 'status' => $complete ? (D::cmp(D::sub($open, $gl), '0') === 0 ? 'balanced' : 'difference') : 'needs_evidence'], 'result' => $unknown || ! $complete ? 'needs_evidence' : (D::cmp(D::sub($open, $gl), '0') === 0 ? 'review_complete' : 'difference'), 'coverage' => ['invoice_window' => [$e['snapshot']->period_start, $cutoff], 'internal_reconciliation_ids' => $e['run']->reconciliation_ids ?? [], 'internal_reconciliation_exhaustive' => false, 'ledger_capacity_proof' => 'Exact positive residual only with full history, bound invoice debit total and all BP credit capacity already applied; net equality alone insufficient', 'scope' => 'Snapshot window, currency, control account and optional BP only; no global company total'], 'evidence_scope' => 'Source applications only; approval does not create SAP settlement or external verification'];
    }

    private function apply(array &$all, string $invoice, string $key, string $amount, string $date, string $kind, string $source, string $journal, array $components = []): void
    {
        if (isset($all[$invoice][$key])) {
            throw new DomainException('SETTLEMENT_DUPLICATE_APPLICATION');
        }$all[$invoice][$key] = ['key' => $key, 'kind' => $kind, 'source_key' => $source, 'journal_id' => $journal, 'amount' => $amount, 'date' => $date] + $components;
    }

    private function date(mixed $value): string
    {
        $s = is_string($value) ? substr($value, 0, 10) : '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if (! $d || $d->format('Y-m-d') !== $s) {
            throw new DomainException('SETTLEMENT_DATE_UNPROVEN');
        }

        return $s;
    }

    private function aging(string $due, string $cutoff): string
    {
        $days = (int) (new \DateTimeImmutable($due))->diff(new \DateTimeImmutable($cutoff))->format('%r%a');

        return $days <= 0 ? 'current' : ($days <= 30 ? '1_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : '90_plus')));
    }

    private function docAmount(array $doc, string $currency, string $lc): string
    {
        return D::of($doc[$currency === $lc ? 'DocTotal' : 'DocTotalFc'] ?? null, 'sap', false);
    }

    public function lineSigned(#[\SensitiveParameter] array $line, string $currency, string $lc): string
    {
        if ($currency === $lc && empty($line['FCCurrency'])) {
            $debit = D::of($line['Debit'] ?? null, 'sap', false);
            $credit = D::of($line['Credit'] ?? null, 'sap', false);
        } else {
            if (($line['FCCurrency'] ?? null) !== $currency) {
                throw new DomainException('SETTLEMENT_JOURNAL_CURRENCY');
            }$debit = D::of($line['FCDebit'] ?? null, 'sap', false);
            $credit = D::of($line['FCCredit'] ?? null, 'sap', false);
        }
        if (D::cmp($debit, '0') > 0 && D::cmp($credit, '0') > 0) {
            throw new DomainException('SETTLEMENT_JOURNAL_AMBIGUOUS');
        }

        return D::sub($debit, $credit);
    }

    private function documentJournal(#[\SensitiveParameter] array $doc, #[\SensitiveParameter] array $journals, string $type, string $control, string $currency, string $lc, int $direction, string $total, ?array &$diagnostic = null): array
    {
        $id = (string) ($doc['TransNum'] ?? '');
        $je = $journals[$id] ?? throw new DomainException('DOCUMENT_JOURNAL_MISSING');
        if (($je['OriginalJournal'] ?? null) !== $type || (string) ($je['Original'] ?? '') !== (string) $doc['DocEntry'] || $this->date($je['ReferenceDate'] ?? null) !== $this->date($doc['DocDate'] ?? null)) {
            throw new DomainException('DOCUMENT_JOURNAL_IDENTITY');
        }$sum = '0.0000';
        foreach ($je['JournalEntryLines'] ?? [] as $line) {
            if (($line['AccountCode'] ?? null) === $control && ($line['ShortName'] ?? null) === ($doc['CardCode'] ?? null)) {
                $sum = D::add($sum, $this->lineSigned($line, $currency, $lc));
            }
        }$sum = $direction === 1 ? $sum : D::sub('0', $sum);
        if (D::cmp($sum, $total) !== 0) {
            $diagnostic = ['kind'=>'DOCUMENT_CONTROL_TOTAL','source_key'=>(string)$doc['DocEntry'],'journal_id'=>$id,'document_total'=>$total,'journal_total'=>$sum,'difference'=>D::sub($total,$sum)];
            throw new DomainException('DOCUMENT_CONTROL_TOTAL_CONFLICT');
        }

        return ['journal_id' => $id, 'amount' => $sum];
    }

    private function economicJournal(#[\SensitiveParameter] array $doc, #[\SensitiveParameter] array $journals, string $type, string $control, string $currency, string $lc, int $direction): array
    {
        $found = $this->economicIndex[$type.':'.$doc['DocEntry']] ?? [];
        if (count($found) !== 1) {
            throw new DomainException('PAYMENT_JOURNAL_IDENTITY');
        }$je = $found[0];
        if ($this->date($je['ReferenceDate'] ?? null) !== $this->date($doc['DocDate'] ?? null)) {
            throw new DomainException('PAYMENT_JOURNAL_DATE');
        }$sum = '0.0000';
        foreach ($je['JournalEntryLines'] ?? [] as $line) {
            if (($line['AccountCode'] ?? null) === $control && ($line['ShortName'] ?? null) === ($doc['CardCode'] ?? null)) {
                $sum = D::add($sum, $this->lineSigned($line, $currency, $lc));
            }
        }$sum = $direction === 1 ? $sum : D::sub('0', $sum);
        if (D::cmp($sum, '0') <= 0) {
            throw new DomainException('PAYMENT_JOURNAL_DIRECTION');
        }

        return ['journal_id' => (string) $je['JdtNum'], 'amount' => $sum];
    }

    private function journalRow(#[\SensitiveParameter] array $journals, string $id, int $lineId, string $control, string $bp, string $currency, string $lc, int $direction, string $amount, string $date): array
    {
        $je = $journals[$id] ?? throw new DomainException('IR_JOURNAL_MISSING');
        if ($this->date($je['ReferenceDate'] ?? null) > $date) {
            throw new DomainException('IR_JOURNAL_FUTURE');
        }$line = collect($je['JournalEntryLines'] ?? [])->firstWhere('Line_ID', $lineId);
        if (! $line || ($line['AccountCode'] ?? null) !== $control || ($line['ShortName'] ?? null) !== $bp) {
            throw new DomainException('IR_JOURNAL_NAMESPACE');
        }$value = $this->lineSigned($line, $currency, $lc);
        $value = $direction === 1 ? $value : D::sub('0', $value);
        if (D::cmp($value, $amount) < 0) {
            throw new DomainException('IR_JOURNAL_CAPACITY');
        }

        return ['journal_id' => $id, 'line_id' => $lineId, 'amount' => $value];
    }

    private function paymentCash(array $doc, string $currency, string $lc): ?string
    {
        return app(PaymentInstruments::class)->total($doc, $currency, $lc);
    }

    public function publish(ReconciliationSnapshot $s): void
    {
        $p = $this->policy();
        foreach ($s->payload['rows'] as $row) {
            $p['model']::create(['id' => (string) Str::uuid(), 'reconciliation_snapshot_id' => $s->id, 'company_id' => $s->company_id, 'sap_data_source_id' => $s->sap_data_source_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'invoice_key' => $row['invoice_key'], 'card_code' => $row['card_code'], 'card_hash' => hash_hmac('sha256', $row['card_code'], config('intake.account_hash_key')), 'currency_code' => $s->currency_code, 'cutoff' => $s->cutoff, 'due_date' => $row['due_date'], 'document_total' => $row['document_total'], 'known_applied' => $row['known_applied'], 'residual_upper_bound' => $row['residual_upper_bound'], 'open_amount' => $row['open_amount'], 'status' => $row['status'], 'aging_bucket' => $row['aging_bucket'], 'reason_codes' => $row['reasons'], 'result_hash' => app(SnapshotEvidence::class)->hash($row)]);
        }
    }
}
