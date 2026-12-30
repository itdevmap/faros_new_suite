<?php

namespace App\Services\Reconciliation;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapLocalCurrency;
use App\Support\Decimal;
use DomainException;
use Illuminate\Database\Eloquent\Collection;

/** Read-only findings from authenticated FAROS snapshots and bank evidence. */
final class PaymentFindings
{
    private const OBJECTS = ['ChartOfAccounts', 'JournalEntries', 'Invoices', 'PurchaseInvoices', 'IncomingPayments', 'VendorPayments'];

    public function accounts(array $companies, ?int $sourceId, string $start, string $cutoff): Collection
    {
        $environment = config('faros.data_partition');
        $sources = SapDataSource::select('sap_data_sources.id')->whereIn('sap_data_sources.company_id', $companies)
            ->whereColumn('sap_data_sources.company_id', 'bank_accounts.company_id')
            ->where('sap_data_sources.environment', $environment)->where('sap_data_sources.is_active', true)
            ->when($sourceId, fn ($query, $id) => $query->whereKey($id));
        $latestStatement = ApprovedStatementSnapshot::select('approved_at')->whereColumn('bank_account_id', 'bank_accounts.id')
            ->where('approved_statement_snapshots.environment', $environment)->where('period_start', '<=', $cutoff)
            ->where('period_end', '>=', $start)->orderByDesc('approved_at')->limit(1);

        return BankAccount::whereIn('bank_accounts.company_id', $companies)->whereIn('bank_accounts.sap_data_source_id', $sources)
            ->where('bank_accounts.environment', $environment)->where('bank_accounts.is_active', true)
            ->orderByDesc($latestStatement)->orderBy('bank_code')->orderBy('id')->get();
    }

    public function source(BankAccount $account): SapDataSource
    {
        $source = SapDataSource::where('company_id', $account->company_id)->where('environment', $account->environment)
            ->where('is_active', true)->findOrFail($account->sap_data_source_id);
        $this->assertSource($account, $source);

        return $source;
    }

    public function assertSource(BankAccount $account, SapDataSource $source): void
    {
        if (! $account->is_active || ! $source->is_active || $source->environment !== config('faros.data_partition')
            || $account->environment !== $source->environment || $account->sap_data_source_id !== $source->id
            || $account->company_id !== $source->company_id) {
            throw new DomainException('Sumber SAP tidak sesuai dengan rekening yang dipilih.');
        }
    }

    public function read(User $actor, BankAccount $account, string $start, string $cutoff): array
    {
        return $this->overview($actor, $account, $start, $cutoff)['candidates'];
    }

    public function overview(User $actor, BankAccount $account, string $start, string $cutoff): array
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        $source = $this->source($account);
        $visible = array_filter(['ar', 'ap'], fn ($module) => $access->allows($actor, $module.'.view', $account->company_id));
        if ($visible === []) {
            return ['candidates' => [], 'matched_mutations' => 0, 'payment_origin_mutations' => 0, 'balance_mismatch_invoices' => 0];
        }

        return app(BankDisplayReadScope::class)->run(function () use ($actor, $account, $source, $start, $cutoff, $visible) {
            $snapshot = SapSnapshot::withRequiredObjects(self::OBJECTS)->where('company_id', $account->company_id)
                ->where('sap_data_source_id', $source->id)->where('environment', $source->environment)
                ->where('company_db', $source->company_db)
                ->where('period_start', '<=', $start)->where('period_end', '>=', $cutoff)->inPublicationOrder()->first();
            if (! $snapshot) {
                throw new DomainException('Snapshot FAROS yang mencakup periode serta jurnal, invoice, dan pembayaran AR/AP belum tersedia untuk rekening ini.');
            }
            $reader = app(SnapshotEvidence::class);
            $context = $reader->publishedContext($snapshot->id, self::OBJECTS, $cutoff);
            $this->assertSource($account, $context['source']);
            $verified = $reader->read($snapshot->id, self::OBJECTS, $cutoff, financial: true);
            $objects = $verified['objects'];
            $localCurrency = app(SapLocalCurrency::class)->resolve($context['source']);
            if (! $localCurrency) {
                throw new DomainException('Bukti mata uang lokal perusahaan belum tersedia di FAROS.');
            }
            $pairs = $this->pairs($actor, $account, $snapshot, $start, $cutoff);

            return $this->combine($objects, $pairs, $account, $context, $localCurrency, $cutoff, $visible);
        });
    }

    private function pairs(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $cutoff): array
    {
        $statements = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)
            ->where('period_start', '<=', $cutoff)->where('period_end', '>=', $start)->orderByDesc('approved_at')->get();
        $pairs = $conflicts = [];
        foreach ($statements->unique(fn ($statement) => $statement->period_start.'|'.$statement->period_end) as $statement) {
            $analysis = app(BankGlAnalysis::class)->read($actor, $account, $snapshot->id, $cutoff, $statement->id,
                periodStart: $start, exportTrace: true);
            foreach ($analysis['trace']['rows'] ?? [] as $row) {
                if ($row['status_group'] !== 'matched' || ($row['status'] === 'allocated' && $row['case_status'] !== 'matched')) {
                    continue;
                }
                $key = $row['bank']['id'].'|'.$row['gl']['key'];
                if (isset($pairs[$key]) && $pairs[$key] !== $row) {
                    $conflicts[$row['bank']['id']] = true;
                }
                $pairs[$key] = $row;
            }
        }
        $states = BankMatchCurrent::where('bank_account_id', $account->id)->where('sap_data_source_id', $account->sap_data_source_id)
            ->where('company_id', $account->company_id)->where('environment', $account->environment)
            ->whereIn('bank_transaction_id', array_unique(array_column(array_column($pairs, 'bank'), 'id')))
            ->where('matching_status', 'MATCHED')->whereIn('workflow_status', ['READY_FOR_REVIEW', 'ALLOCATED', 'FINALIZED'])
            ->get()->keyBy('bank_transaction_id');
        app(BankMatchingState::class)->verifyMany($states);
        $byBank = collect($pairs)->groupBy('bank.id')->map(fn ($rows) => Decimal::sum($rows->pluck('amount')->all()));
        $byGl = collect($pairs)->groupBy('gl.key')->map(fn ($rows) => Decimal::sum($rows->pluck('amount')->all()));

        return array_filter($pairs, function ($row) use ($states, $conflicts, $byBank, $byGl) {
            $bank = $row['bank'];
            $gl = $row['gl'];

            return $states->has($bank['id']) && ! isset($conflicts[$bank['id']])
                && Decimal::cmp($byBank[$bank['id']], $bank['signed']) === 0
                && Decimal::cmp(Decimal::abs($byGl[$gl['key']]), $gl['amount']) <= 0;
        });
    }

    private function combine(array $objects, array $pairs, BankAccount $account, array $context, string $localCurrency, string $cutoff, array $visible): array
    {
        $references = app(InvoiceSourceReferences::class);
        $facts = app(DocumentSourceFacts::class);
        $journals = collect($objects['JournalEntries'])->keyBy('JdtNum');
        $invoicesByJournal = $invoices = $paid = $referencedPayments = [];
        foreach (['ar' => ['Invoices', 'IncomingPayments', ['13', 'it_Invoice']], 'ap' => ['PurchaseInvoices', 'VendorPayments', ['18', 'it_PurchaseInvoice']]] as $module => [$family, $payments, $types]) {
            $byEntry = $byNumber = [];
            foreach ($objects[$payments] as $payment) {
                $byEntry[(string) $payment['DocEntry']][] = $payment;
                if (! empty($payment['DocNum'])) {
                    $byNumber[(string) $payment['DocNum']][] = $payment;
                }
                if ($facts->excluded($payment)) {
                    continue;
                }
                foreach ($payment['PaymentInvoices'] ?? [] as $application) {
                    if (in_array((string) ($application['InvoiceType'] ?? ''), $types, true)) {
                        $paid[$module.':'.($application['DocEntry'] ?? '')][] = ['payment' => $payment, 'application' => $application];
                    }
                }
            }
            foreach ($objects[$family] as $invoice) {
                $id = $module.':'.(string) $invoice['DocEntry'];
                $invoices[$id][] = $invoice;
                foreach (array_unique($references->referencedJournals($invoice)) as $journal) {
                    $invoicesByJournal[$journal][$id] = 'reference';
                }
                if (! empty($invoice['TransNum'])) {
                    $invoicesByJournal[(string) $invoice['TransNum']][$id] ??= 'native';
                }
                foreach ($references->referencedPayments($invoice, $payments) as $reference) {
                    $matches = $reference['entry'] !== null ? ($byEntry[$reference['entry']] ?? []) : ($byNumber[$reference['number']] ?? []);
                    if (count($matches) !== 1 || ($reference['number'] !== null && (string) ($matches[0]['DocNum'] ?? '') !== $reference['number'])) {
                        $referencedPayments[$id][] = null;
                    } elseif (! $facts->excluded($matches[0])) {
                        $referencedPayments[$id][] = (string) $matches[0]['DocEntry'];
                    }
                }
            }
        }

        $legs = $paymentOrigins = $mutationsWithPayment = $paymentJournals = $otherJournals = [];
        foreach ($pairs as $row) {
            $journalKey = $row['gl']['journal_key'];
            $journal = $journals->get($journalKey);
            $paymentModule = match ((string) ($journal['OriginalJournal'] ?? '')) {
                '24', 'ttReceipt' => 'ar',
                '46', 'ttVendorPayment' => 'ap',
                default => null,
            };
            if ($paymentModule !== null) {
                $paymentJournals[$journalKey][$paymentModule] = true;
            } elseif ($journal !== null) {
                $otherJournals[$journalKey] = true;
            }
        }
        if (array_intersect_key($otherJournals, $invoicesByJournal) !== []) {
            $paymentJournals += $this->paymentJournalReferences($context['snapshot'], $otherJournals);
        }
        foreach ($pairs as $row) {
            $journalKey = $row['gl']['journal_key'];
            if (isset($paymentJournals[$journalKey])) {
                $mutationsWithPayment[$row['bank']['id']] = true;
                if (array_intersect($visible, array_keys($paymentJournals[$journalKey]))) {
                    $paymentOrigins[$row['bank']['id']] = true;
                }
            }
        }

        foreach ($pairs as $row) {
            if (isset($mutationsWithPayment[$row['bank']['id']])) {
                continue;
            }
            $journalKey = $row['gl']['journal_key'];
            $invoiceIds = $invoicesByJournal[$journalKey] ?? [];
            $journal = $journals->get($journalKey);
            if (count($invoiceIds) !== 1 || ! $journal || ($journal['UseAutoStorno'] ?? null) !== 'tNO'
                || ! array_key_exists('StornoDate', $journal) || ! empty($journal['StornoDate'])) {
                continue;
            }
            $id = array_key_first($invoiceIds);
            $invoice = count($invoices[$id]) === 1 ? $invoices[$id][0] : [];
            $partner = $invoice['CardCode'] ?? '';
            $partnerLines = array_filter($journal['JournalEntryLines'], fn ($line) => ($line['AccountCode'] ?? null) !== $account->gl_account && ($line['ShortName'] ?? null) === $partner);
            if ($partner === '' || $partnerLines === [] || ! $this->linksInvoice($journal, $invoice, $id, $invoiceIds[$id])
                || $row['direction'] !== (str_starts_with($id, 'ar:') ? 'in' : 'out')) {
                continue;
            }
            $legs[$id][] = ['mutation_id' => $row['bank']['id'], 'bank_account_id' => $account->id,
                'date' => $row['bank']['date'], 'journal' => $journalKey, 'gl_key' => $row['gl']['key'],
                'amount' => Decimal::abs($row['amount']),
                'journal_hash' => app(MatchingEvidence::class)->hash($journal)];
        }

        $eligible = [];
        $balanceMismatches = 0;
        foreach ($legs as $id => $allocations) {
            [$module, $invoiceKey] = explode(':', $id, 2);
            $invoice = $invoices[$id][0];
            $date = substr($invoice['DocDate'] ?? '', 0, 10);
            if (! in_array($module, $visible, true) || $date === '' || $date > $cutoff
                || ($invoice['DocCurrency'] ?? null) !== $account->currency_code
                || ($invoice['DocumentStatus'] ?? null) !== 'bost_Open' || $facts->cancellation($invoice) !== 'ACTIVE'
                || app(DocumentExposure::class)->hasDrawnAdvance($invoice)) {
                continue;
            }
            $foreign = $localCurrency !== $account->currency_code;
            try {
                $total = Decimal::of($invoice[$foreign ? 'DocTotalFc' : 'DocTotal'] ?? null, 'sap', false);
                $applied = Decimal::of($invoice[$foreign ? 'PaidToDateFC' : 'PaidToDate'] ?? null, 'sap', false);
            } catch (DomainException) {
                continue;
            }
            $outstanding = Decimal::sub($total, $applied);
            if (Decimal::cmp($outstanding, '0') <= 0 || ! $this->verifiedPriorPayments($paid[$id] ?? [], $invoice,
                $referencedPayments[$id] ?? [], $foreign, min(array_column($allocations, 'date')), $applied)) {
                continue;
            }
            if (Decimal::cmp($outstanding, Decimal::sum(array_column($allocations, 'amount'))) !== 0) {
                $balanceMismatches++;

                continue;
            }
            usort($allocations, fn ($a, $b) => [$a['date'], $a['mutation_id'], $a['gl_key']] <=> [$b['date'], $b['mutation_id'], $b['gl_key']]);
            $eligible[$id] = [
                'module' => $module, 'payment_type' => $module === 'ar' ? 'IP' : 'OP', 'invoice_key' => $invoiceKey,
                'invoice_number' => (string) ($invoice['DocNum'] ?? $invoiceKey), 'partner' => $invoice['CardCode'],
                'currency' => $account->currency_code, 'outstanding' => $outstanding, 'allocations' => $allocations,
                'snapshot_id' => $context['snapshot']->id, 'source_version' => $context['source']->version,
                'company_db' => $context['source']->company_db, 'environment' => $context['source']->environment,
            ];
        }
        ksort($eligible);

        return ['candidates' => $eligible, 'matched_mutations' => count(array_unique(array_column(array_column($pairs, 'bank'), 'id'))),
            'payment_origin_mutations' => count($paymentOrigins), 'balance_mismatch_invoices' => $balanceMismatches];
    }

    private function paymentJournalReferences(SapSnapshot $snapshot, array $wanted): array
    {
        if ($wanted === []) {
            return [];
        }
        $references = app(InvoiceSourceReferences::class);
        $facts = app(DocumentSourceFacts::class);
        $evidence = app(SnapshotEvidence::class);
        $journalModules = [];
        // Payment references are omitted from the shared financial projection. Read them
        // from the same authenticated publication without changing the matching projection.
        foreach (['ar' => 'IncomingPayments', 'ap' => 'VendorPayments'] as $module => $family) {
            $payments = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', $family)->lazyById(25);
            foreach ($payments as $row) {
                $payment = $row->payload;
                $journals = $references->referencedJournals($payment);
                if (! empty($payment['TransNum'])) {
                    $journals[] = (string) $payment['TransNum'];
                }
                $linked = array_intersect_key($wanted, array_fill_keys($journals, true));
                if ($linked === []) {
                    continue;
                }
                if ($row->company_id !== $snapshot->company_id || $row->sap_data_source_id !== $snapshot->sap_data_source_id
                    || $row->environment !== $snapshot->environment || $row->company_db !== $snapshot->company_db
                    || ! hash_equals($row->version_hash, $evidence->hash($payment))) {
                    throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
                }
                if (! $facts->excluded($payment)) {
                    foreach (array_keys($linked) as $journal) {
                        $journalModules[$journal][$module] = true;
                    }
                }
            }
        }

        return $journalModules;
    }

    private function linksInvoice(array $journal, array $invoice, string $invoiceId, string $basis): bool
    {
        $type = (string) ($journal['OriginalJournal'] ?? '');
        $origin = (string) ($journal['Original'] ?? '');
        $journalKey = (string) $journal['JdtNum'];
        $invoiceTypes = str_starts_with($invoiceId, 'ar:') ? ['13', 'ttARInvoice'] : ['18', 'ttAPInvoice'];

        return ($basis === 'reference' && in_array($type, ['30', 'ttJournalEntry'], true) && $origin === $journalKey)
            || (in_array($type, $invoiceTypes, true) && $origin === (string) $invoice['DocEntry']
                && (string) ($invoice['TransNum'] ?? '') === $journalKey);
    }

    private function verifiedPriorPayments(array $payments, array $invoice, array $referenced, bool $foreign, string $firstMutation, string $paid): bool
    {
        $facts = app(DocumentSourceFacts::class);
        $dates = app(ArApplicationDates::class);
        $applied = '0.0000';
        $verified = [];
        foreach ($payments as ['payment' => $payment, 'application' => $application]) {
            if ($facts->cancellation($payment) !== 'ACTIVE' || ($payment['DocCurrency'] ?? null) !== $invoice['DocCurrency']
                || ($payment['CardCode'] ?? null) !== $invoice['CardCode']) {
                return false;
            }
            try {
                if ($dates->date($application, $payment, $invoice) >= $firstMutation) {
                    return false;
                }
                $amount = Decimal::of($application[$foreign ? 'AppliedFC' : 'SumApplied'] ?? null, 'sap', false);
            } catch (DomainException) {
                return false;
            }
            if (Decimal::cmp($amount, '0') <= 0) {
                return false;
            }
            $applied = Decimal::add($applied, $amount);
            $verified[] = (string) $payment['DocEntry'];
        }

        return ! in_array(null, $referenced, true) && array_diff($referenced, $verified) === [] && Decimal::cmp($applied, $paid) <= 0;
    }
}
