<?php

namespace Tests\Feature;

use App\Services\AuditTrailService;
use App\Services\Reporting\DisplayAuditQuery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DisplayAuditQueryTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_indexed_union_keeps_exact_audit_scope_and_deduplicates_overlaps(): void
    {
        $this->financeFixture();
        $service = app(AuditTrailService::class);
        foreach (['ar.analysis_completed', 'ap.analysis_completed', 'matching.completed', 'ar.analysis_started', 'ap.analysis_started', 'matching.viewed', 'security.test'] as $action) {
            foreach ([null, $this->company->id] as $company) {
                foreach (['EXPLICIT_QA', 'RELATED_QA', 'UNRELATED_QA'] as $entity) {
                    $service->append('testing', $action, 'qa', $entity, companyId: $company);
                }
            }
        }
        $service = app(DisplayAuditQuery::class);
        foreach ([[], [$this->company->id]] as $companies) {
            foreach ([[], ['EXPLICIT_QA', 'RELATED_QA']] as $entities) {
                $set = DB::query()->selectRaw('? as evidence_entity', ['RELATED_QA']);
                $original = $service->actions()->where(fn ($q) => $q->whereIn('company_id', $companies)->orWhereNull('company_id')
                    ->orWhereIn('entity_id', $entities)->orWhereIn('entity_id', clone $set));
                $bounded = $service->sequences($companies, $entities, clone $set);
                $this->assertSame($original->orderBy('sequence')->pluck('sequence')->all(), $bounded->orderBy('sequence')->pluck('sequence')->all());
                $this->assertEquals(
                    $original->reorder()->selectRaw('COUNT(*) as total, MAX(sequence) as last_sequence')->first(),
                    $bounded->reorder()->selectRaw('COUNT(*) as total, MAX(sequence) as last_sequence')->first(),
                );
            }
        }
    }
}
