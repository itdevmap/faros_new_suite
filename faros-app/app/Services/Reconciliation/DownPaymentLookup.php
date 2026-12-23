<?php

namespace App\Services\Reconciliation;

use App\Models\ApAnalysisRun;
use App\Models\ApDocumentResult;
use App\Models\ArAnalysisRun;
use App\Models\ArDocumentResult;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapLocalCurrency;
use App\Support\Decimal;
use App\Support\OperationalDashboard;
use DomainException;
use Generator;

/** Reads live references for display. Published matching and balances use snapshot evidence. */
class DownPaymentLookup
{
    public function find(User $actor, string $module, string $documentId): array
    {
        $deadline = hrtime(true) + 8_500_000_000;
        $ar = $module === 'ar';
        $model = $ar ? ArDocumentResult::class : ApDocumentResult::class;
        $runModel = $ar ? ArAnalysisRun::class : ApAnalysisRun::class;
        $family = $ar ? 'Invoices' : 'PurchaseInvoices';
        $dpFamily = $ar ? 'DownPayments' : 'PurchaseDownPayments';
        $record = $model::where('family', $family)->findOrFail($documentId);
        $run = $runModel::where('environment', config('faros.data_partition'))->findOrFail($record->{$module.'_analysis_run_id'});
        $access = app(AccessControl::class);
        $access->authorize($actor, $module.'.reconcile', $run->company_id);
        $access->authorize($actor, 'sap.sync.execute', $run->company_id);

        $analysis = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $analysis->verify($actor, $run);
        $document = $analysis->document($record);
        $ids = [];
        foreach ($document['down_payment_evidence'] ?? [] as $reference) {
            $id = (string) ($reference['source_key'] ?? '');
            if (!($reference['settlement_verified'] ?? false) && preg_match('/^[1-9][0-9]{0,9}$/D', $id)) {
                $ids[$id] = true;
            }
        }
        if (!$ids) {
            return ['requested' => 0, 'documents' => []];
        }
        if (count($ids) > 20) {
            throw new DomainException('DP_LOOKUP_TOO_MANY');
        }

        $source = SapDataSource::where('is_active', true)
            ->where('company_id', $run->company_id)
            ->where('company_db', $run->company_db)
            ->where('environment', $run->environment)
            ->where('version', $run->source_version)
            ->findOrFail($run->sap_data_source_id);
        $local = app(SapLocalCurrency::class)->required($source);
        $foreign = $local !== $run->currency_code;
        $journalTypes = $ar ? ['ttDownPayment', 'ttARDownPayment', '203'] : ['ttPurchaseDownPayment', 'ttAPDownPayment', '204'];
        $client = app(SapClient::class);
        [$advances, $journals] = $client->lookupSession($source, $deadline, function (SapClient $sap) use ($source, $ar, $dpFamily, $ids, $document, $run): array {
            $advances = $journalIds = [];
            foreach ($this->read($sap, $source, $ar, $dpFamily, $document['posting_date'], array_keys($ids)) as $page) {
                foreach ($page as $advance) {
                    if (($advance['CardCode'] ?? null) !== $document['card_code'] || ($advance['DocCurrency'] ?? null) !== $run->currency_code) {
                        continue;
                    }
                    $advances[] = $advance;
                    $trans = (string) ($advance['TransNum'] ?? '');
                    if (preg_match('/^[1-9][0-9]{0,9}$/D', $trans)) {
                        $journalIds[$trans] = true;
                    }
                }
            }
            $journals = [];
            if ($journalIds) {
                foreach ($this->read($sap, $source, $ar, 'JournalEntries', $run->cutoff, array_keys($journalIds)) as $page) {
                    foreach ($page as $journal) {
                        $journals[(string) $journal['JdtNum']] = $journal;
                    }
                }
            }

            return [$advances, $journals];
        });

        $rows = [];
        foreach ($advances as $advance) {
            $journal = $journals[(string) ($advance['TransNum'] ?? '')] ?? [];
            $day = substr($advance['DocDate'], 0, 10);
            $journalId = in_array((string) ($journal['OriginalJournal'] ?? ''), $journalTypes, true)
                && (string) ($journal['Original'] ?? '') === (string) $advance['DocEntry']
                && substr($journal['ReferenceDate'] ?? '', 0, 10) === $day
                ? (string) $journal['JdtNum'] : null;
            $rows[] = [
                'number' => \App\Support\SapDocumentNumbers::label($advance['DocNum'] ?? null),
                'type' => match ($advance['DownPaymentType'] ?? null) {
                    'dptRequest', 0, '0' => 'DP Request',
                    'dptInvoice', 1, '1' => 'DP Invoice',
                    default => 'Down Payment',
                },
                'date' => $day,
                'active' => ($advance['Cancelled'] ?? null) === 'tNO' && !in_array($advance['CancelStatus'] ?? null, ['csYes', 'csCancellation'], true),
                'total' => $this->money($advance[$foreign ? 'DocTotalFc' : 'DocTotal'] ?? null, $run->currency_code),
                'paid' => $this->money($advance[$foreign ? 'PaidToDateFC' : 'PaidToDate'] ?? null, $run->currency_code),
                'journal' => $journalId,
            ];
        }
        app(AuditTrailService::class)->append($module, $module.'.down_payment_lookup', $module.'_document_result', $record->id, $actor->id, $run->company_id,
            after: ['source_id' => $source->id, 'counts' => ['requested' => count($ids), 'found' => count($rows)]]);

        return ['requested' => count($ids), 'documents' => $rows];
    }

    private function read(SapClient $sap, SapDataSource $source, bool $ar, string $family, string $cutoff, array $ids): Generator
    {
        return $ar ? $sap->arSelection($source, $family, $cutoff, 'identity', $ids)
            : $sap->apSelection($source, $family, $cutoff, 'identity', $ids);
    }

    private function money(mixed $amount, string $currency): string
    {
        try {
            return app(OperationalDashboard::class)->money(Decimal::of($amount, 'sap', false), $currency);
        } catch (DomainException) {
            return 'Belum tersedia';
        }
    }
}
