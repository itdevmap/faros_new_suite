<?php

namespace App\Services\Reconciliation;

use App\Models\ApAnalysisRun;
use App\Models\ArAnalysisRun;
use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use DateTimeImmutable;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DocumentAnalysisResults
{
    public function viewPeriod(array $filters, string $cutoff): ?DocumentAnalysisPeriod
    {
        $period = DocumentAnalysisPeriod::fromInput($filters);
        $from = $filters['date_from'] ?? $period?->from;
        $to = $filters['date_to'] ?? $period?->to;
        if ($from === null || $to === null) {
            return null;
        }

        return DocumentAnalysisPeriod::fromInput([
            'analysis_from' => $from,
            'analysis_to' => $from <= $cutoff ? min($to, $cutoff) : $to,
        ]);
    }

    public function query(string $module, SapSnapshot $snapshot, string $cutoff, string $currency): Builder
    {
        $model = $module === 'ar' ? ArAnalysisRun::class : ApAnalysisRun::class;
        $table = $module.'_analysis_runs';

        return $model::select($table.'.*')
            ->selectSub(AuditEvent::select('sequence')->whereColumn('entity_id', $table.'.id')
                ->where('action', $module.'.analysis_queued')->orderByDesc('sequence')->limit(1), 'request_sequence')
            ->where('sap_data_source_id', $snapshot->sap_data_source_id)
            ->whereIn('sap_snapshot_id', app(PublicationIdentity::class)->ids($snapshot))->where('cutoff', $cutoff)->where('currency_code', $currency)
            ->orderByDesc('request_sequence');
    }

    /** Allocate each posting date to the newest completed run that covers it. */
    public function covering(
        Builder $query,
        ArAnalysis|ApAnalysis $analysis,
        DocumentAnalysisPeriod $period,
        int $sourceVersion,
    ): array {
        $code = $analysis->code();
        $uncovered = [[$period->from, $period->to]];
        $plan = [];
        foreach ((clone $query)->where('status', 'completed')->where('source_version', $sourceVersion)->cursor() as $run) {
            try {
                if (($run->payload['code'] ?? null) !== $code) {
                    continue;
                }
                $coverage = DocumentAnalysisPeriod::fromRun($run);
            } catch (DecryptException|DomainException) {
                continue;
            }
            if ($coverage === null || ($coverage->includes($period->from) && $coverage->includes($period->to))) {
                return [$run->id => ['run' => $run, 'windows' => [[$period->from, $period->to]]]];
            }

            $remaining = [];
            $windows = [];
            foreach ($uncovered as [$from, $to]) {
                $start = max($from, $coverage->from);
                $end = min($to, $coverage->to);
                if ($start > $end) {
                    $remaining[] = [$from, $to];

                    continue;
                }
                $windows[] = [$start, $end];
                if ($from < $start) {
                    $remaining[] = [$from, (new DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d')];
                }
                if ($end < $to) {
                    $remaining[] = [(new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d'), $to];
                }
            }
            if ($windows !== []) {
                $plan[$run->id] = ['run' => $run, 'windows' => $windows];
            }
            if ($remaining === []) {
                return $plan;
            }
            $uncovered = $remaining;
        }

        return [];
    }

    public function restrictMergedRows(Builder $documents, string $module, string $invoiceFamily, array $mergedWindows): void
    {
        $table = $module.'_document_results';
        $runColumn = $module.'_analysis_run_id';
        // Restrict invoices to non-overlapping windows. Payment evidence may occur
        // in multiple runs or outside the posting windows, so keep one copy per source key.
        foreach ($mergedWindows as $windowsByRun) {
            $documents->where(function (Builder $query) use ($table, $runColumn, $invoiceFamily, $windowsByRun) {
                $query->whereNotIn($runColumn, array_keys($windowsByRun));
                $earlierRuns = [];
                foreach ($windowsByRun as $runId => $windows) {
                    $query->orWhere(function (Builder $runRows) use ($runColumn, $runId, $table, $invoiceFamily, $windows, $earlierRuns) {
                        $runRows->where($runColumn, $runId)->where(function (Builder $rows) use ($runColumn, $table, $invoiceFamily, $windows, $earlierRuns) {
                            $rows->where(function (Builder $invoices) use ($invoiceFamily, $windows) {
                                $invoices->where('family', $invoiceFamily)->where(function (Builder $dates) use ($windows) {
                                    foreach ($windows as $window) {
                                        $dates->orWhereBetween('posting_date', $window);
                                    }
                                });
                            })->orWhere(function (Builder $payments) use ($table, $runColumn, $invoiceFamily, $earlierRuns) {
                                $payments->where('family', '!=', $invoiceFamily);
                                if ($earlierRuns !== []) {
                                    $payments->whereNotExists(app(AnalysisResultRecords::class)->rows(substr($table, 0, 2), 'earlier_payment')->selectRaw('1')
                                        ->whereIn('earlier_payment.'.$runColumn, $earlierRuns)
                                        ->whereColumn('earlier_payment.family', $table.'.family')
                                        ->whereColumn('earlier_payment.source_key', $table.'.source_key'));
                                }
                            });
                        });
                    });
                    $earlierRuns[] = $runId;
                }
            });
        }
    }

    public function request(string $module, User $actor, array $input): ArAnalysisRun|ApAnalysisRun
    {
        $data = Validator::make($input, [
            'sap_snapshot_id' => 'required|uuid',
            'cutoff' => 'required|date_format:Y-m-d|before_or_equal:today',
            'currency' => 'required|regex:/^[A-Z]{3}$/D',
            'request_key' => 'required|uuid',
        ] + DocumentAnalysisPeriod::rules(required: true))->validate();

        $snapshot = SapSnapshot::findOrFail($data['sap_snapshot_id']);
        $permission = $module.'.reconcile';
        $access = app(AccessControl::class);
        $access->authorize($actor, $permission, $snapshot->company_id);
        $period = DocumentAnalysisPeriod::fromInput($data);
        $period->assertCoveredBy($snapshot, $data['cutoff']);
        $analysis = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);

        $runs = DB::transaction(function () use ($data, $module, $actor, $snapshot, $permission, $access, $period, $analysis) {
            $access->lockForMutation($actor, $permission, $snapshot->company_id);
            $source = SapDataSource::whereKey($snapshot->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $model = $module === 'ar' ? ArAnalysisRun::class : ApAnalysisRun::class;
            $hash = $analysis->inputHash($snapshot->id, $data['cutoff'], $data['currency'], $source->version, $period);
            $previous = $model::where('actor_id', $actor->id)->where('request_key', hash('sha256', $data['request_key']))->sharedLock()->first();
            if ($previous && ! hash_equals($hash, $previous->input_hash)) {
                throw new DomainException(strtoupper($module).'_IDEMPOTENCY_CONFLICT');
            }

            $query = $this->query($module, $snapshot, $data['cutoff'], $data['currency'])->sharedLock();
            $completed = (clone $query)->where('input_hash', $hash)->where('status', 'completed')->first();
            if ($completed) {
                return [$completed];
            }
            $covering = $this->covering($query, $analysis, $period, $source->version);

            return $covering ? array_values(array_column($covering, 'run')) : [$analysis->request($actor, $data)];
        }, 3);

        $run = $runs[0];
        if ($run->status === 'completed') {
            try {
                foreach ($runs as $result) {
                    $analysis->integrity($result);
                }
            } catch (DomainException|DecryptException) {
                // An explicit request may rebuild a display whose stored result failed proof verification.
                return $analysis->request($actor, $data);
            }
        }

        return $run;
    }
}
