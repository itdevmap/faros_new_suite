<?php

namespace Tests\Feature;

use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Deliberately no DatabaseTransactions: second connection must observe committed audit events. */
class AuditVisibilityPhase09Test extends TestCase
{
    private function concurrentHead(): void
    {
        $this->assertSame(config('database.connections.mysql.database'), DB::selectOne('SELECT DATABASE() AS schema_name')->schema_name);
        config(['database.connections.cash_audit_probe' => config('database.connections.mysql')]);
        DB::setDefaultConnection('cash_audit_probe');
        try {
            app(AuditTrailService::class)->append('qa', 'qa.audit_concurrent_head', 'audit_probe', after: ['reason_code' => 'TWO_CONNECTION_MVCC_REGRESSION']);
        } finally {
            DB::setDefaultConnection('mysql');
            DB::purge('cash_audit_probe');
        }
    }

    public function test_full_chain_verification_is_current_when_outer_read_view_predates_committed_head(): void
    {
        DB::beginTransaction();
        try {
            DB::table('companies')->count(); // Establish the outer REPEATABLE READ snapshot.
            $this->concurrentHead();
            $this->assertTrue(app(AuditTrailService::class)->verify(), 'A valid chain must not fail because the outer transaction has an older consistent-read view.');
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_atomic_append_uses_current_latest_event_after_another_connection_commits(): void
    {
        DB::beginTransaction();
        try {
            DB::table('companies')->count();
            $this->concurrentHead();
            $id = app(AuditTrailService::class)->append('qa', 'qa.audit_outer_append', 'audit_probe', after: ['reason_code' => 'TWO_CONNECTION_MVCC_REGRESSION']);
            DB::commit();
            $this->assertTrue(app(AuditTrailService::class)->authenticate($id));
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }
}
