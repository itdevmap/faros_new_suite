<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDefinition;
use App\Services\Closing\ClosingPnlCandidates;
use App\Services\Closing\ClosingSource;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Console\Command;
use Throwable;

class ClosingMappingCandidates extends Command
{
    protected $signature = 'faros:closing:mapping-candidates {--actor=} {--sap-environment=Production}';

    protected $description = 'Read actual source-specific COA candidates for Finance; never changes report classifications or SAP.';

    public function handle(): int
    {
        try {
            $actor = User::findOrFail($this->option('actor'));
            $environment = $this->option('sap-environment');
            if (! in_array($environment, ['Testing', 'Production'], true)) {
                throw new \DomainException('SAP_ENVIRONMENT_INVALID');
            }
            $out = [];
            foreach (Company::where('is_active', true)->orderBy('company_code')->get() as $c) {
                app(ClosingAccess::class)->authorize($actor, 'profit-loss', [$c->id], true);
                $sources = SapDataSource::where('company_id', $c->id)->where('environment', $environment)->where('is_active', true)->get();
                if ($sources->count() !== 1) {
                    $out[] = ['company' => $c->company_code, 'status' => 'VALIDATION BLOCKED', 'reason' => 'SOURCE_MISSING_OR_AMBIGUOUS', 'candidates' => []];

                    continue;
                }
                $s = $sources->first();
                $snap = SapSnapshot::withClosingPublications()->where('sap_data_source_id', $s->id)->where('company_id', $c->id)->where('environment', $s->environment)->where('company_db', $s->company_db)
                    ->whereIn('sap_sync_run_id', SapSyncRun::where('sap_data_source_id', $s->id)->where('source_version', $s->version)->where('status', 'completed')->select('id'))->orderByDesc('captured_at')->first();
                if (! $snap) {
                    $out[] = ['company' => $c->company_code, 'status' => 'DATA INCOMPLETE', 'reason' => 'SNAPSHOT_MISSING', 'candidates' => []];

                    continue;
                }
                app(SnapshotEvidence::class)->read($snap->id, ['ChartOfAccounts'], $snap->period_end, current: false, financial: true, retain: false, includeClosing: true);
                $candidates = app(ClosingPnlCandidates::class)->build(iterator_to_array(app(ClosingSource::class)->rows($snap, 'ChartOfAccounts')), app(ClosingDefinition::class)->profile($s));
                if ($s->fresh()->only(['company_id', 'environment', 'company_db', 'version', 'is_active']) !== $s->only(['company_id', 'environment', 'company_db', 'version', 'is_active'])) {
                    throw new \DomainException('CLOSING_SOURCE_CHANGED');
                }
                app(ClosingAccess::class)->authorize($actor, 'profit-loss', [$c->id], true);
                $auditId = app(AuditTrailService::class)->append('closing', 'closing.mapping_candidates_read', 'sap_snapshot', $snap->id, $actor->id, $c->id,
                    after: ['source_id' => $s->id, 'version' => $s->version, 'checksum' => hash('sha256', json_encode($candidates, JSON_THROW_ON_ERROR)), 'counts' => ['candidates' => count($candidates)]]);
                $out[] = ['company' => $c->company_code, 'company_db' => $s->company_db, 'environment' => $s->environment, 'source_id' => $s->id, 'source_version' => $s->version,
                    'snapshot_id' => $snap->id, 'snapshot_hash' => $snap->content_hash, 'captured_at' => $snap->captured_at,
                    'status' => ! $candidates ? 'DATA INCOMPLETE' : (in_array('UNMAPPED', array_column($candidates, 'status'), true) ? 'UNMAPPED' : 'SOURCE DATA VERIFIED'),
                    'audit_id' => $auditId, 'official_report_matched' => false, 'candidates' => $candidates];
            }
            $this->line(json_encode(['at' => gmdate('c'), 'matrix' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Candidate review refused: '.($e instanceof \DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_CANDIDATES_ACCESS_OR_SOURCE_BLOCKED'));

            return self::FAILURE;
        }
    }
}
