<?php

namespace Tests\Feature;

use App\Services\AuditReadIndex;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\MatchingEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class AuditReadIndexTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_entity_first_index_preserves_complete_records_and_latest_replay_checks(): void
    {
        $this->financeFixture();
        $index = collect(Schema::getIndexes('audit_events'))->firstWhere('name', 'audit_entity_action_sequence');
        $this->assertSame(['entity_id', 'action', 'sequence'], $index['columns']);
        $entity = (string) Str::uuid();
        $action = 'matching.test_proof';
        $audit = app(AuditTrailService::class);
        $evidence = app(MatchingEvidence::class);
        $first = $audit->append('bank', $action, 'qa', $entity, after: ['checksum' => 'first']);
        $this->assertSame($first, $evidence->event($action, $entity, 'first')->id);
        // Different action names must not let index traversal change replay order.
        $audit->append('bank', 'matching.zzz_history', 'qa', $entity, after: ['checksum' => 'other-action']);
        $last = $audit->append('bank', $action, 'qa', $entity, after: ['checksum' => 'newest']);
        $base = DB::table('audit_events')->whereIn('entity_id', [$entity])->orderBy('sequence');
        $indexed = app(AuditReadIndex::class)->prefer(clone $base, 'audit_entity_action_sequence');
        $plan = DB::select('EXPLAIN '.$indexed->toSql(), $indexed->getBindings());
        $this->assertSame('audit_entity_action_sequence', $plan[0]->key);
        $this->assertSame((clone $base)->get()->toJson(), $indexed->get()->toJson());
        $this->assertSame($last, $evidence->latestRecords($action, [$entity])->get($entity)->id);
        $this->assertSame($last, $evidence->event($action, $entity, 'newest')->id);
        $this->expectExceptionMessage('BANK_MATCH_EVIDENCE_INTEGRITY');
        $evidence->event($action, $entity, 'first');
    }
}
