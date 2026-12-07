<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\ReconciliationCase;
use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankSwitchPerformanceTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private array $cacheKeys = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        Event::listen(KeyWritten::class, function ($event) {
            if (str_starts_with($event->key, 'faros:bank:workspace:')) { $this->cacheKeys[] = $event->key; }
        });
    }

    protected function tearDown(): void
    {
        foreach (array_unique($this->cacheKeys) as $key) { Cache::store('file')->forget($key); }
        parent::tearDown();
    }

    private function projection(): array
    {
        return app(BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02');
    }

    private function url(array $extra = []): string
    {
        return '/workspace/bank?'.http_build_query($extra + ['mode' => 'operational', 'tab' => 'Matching', 'legacy' => 1, 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02']);
    }

    public function test_switch_reuses_encrypted_immutable_display_evidence_without_reading_raw_payloads(): void
    {
        $first = $this->projection();
        $queries = [];
        DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });
        $next = $this->projection();
        $this->assertSame($first['lines'], $next['lines']);
        $this->assertSame($first['payments'], $next['payments']);
        $raw = array_filter($queries, fn ($sql) => str_contains($sql, 'sap_snapshot_rows') && (str_contains($sql, 'payload') || str_contains($sql, 'select *')));
        $this->assertCount(0, $raw);
        $value = Cache::store('file')->get($this->cacheKeys[0]);
        $this->assertStringNotContainsString('SYNTHETIC OPENING', $value);
        $this->assertIsArray(json_decode(Crypt::decryptString($value), true));
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->actingAs($this->maker)->get($this->url(['bank_transaction_id' => $this->tx[0]->id]))->assertOk()->assertSee('data-bank-transactions', false)->assertSee('200000.0000');
        $this->get($this->url(['bank_transaction_id' => $this->tx[1]->id]))->assertOk()->assertSee('300000.0000')->assertSee('Tanggal sama');
    }

    public function test_corrupt_expired_or_wrong_scope_cache_rebuilds_from_original_evidence(): void
    {
        $first = $this->projection();
        $key = $this->cacheKeys[0];
        $payload = json_decode(Crypt::decryptString(Cache::store('file')->get($key)), true);
        foreach (['not-authentic-ciphertext', Crypt::encryptString(json_encode(array_replace($payload, ['scope' => 'different-scope']))), Crypt::encryptString(json_encode(array_replace($payload, ['verified_at' => time() - 901])))] as $bad) {
            Cache::store('file')->put($key, $bad, 900);
            $this->assertSame($first['lines'], $this->projection()['lines']);
        }
    }

    public function test_warm_projection_does_not_grant_revoked_user_access(): void
    {
        $this->projection();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->expectException(AuthorizationException::class);
        $this->projection();
    }

    public function test_warm_projection_refuses_changed_source_and_outside_cutoff(): void
    {
        $this->projection();
        try {
            app(BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $this->sap->id, '2026-11-03');
            $this->fail('Out-of-window cutoff was accepted');
        } catch (DomainException $e) { $this->assertSame('RECON_SOURCE_OR_CUTOFF', $e->getMessage()); }
        $this->source->increment('version');
        $this->expectExceptionMessage('RECON_SOURCE_OR_CUTOFF');
        $this->projection();
    }

    public function test_new_completed_snapshot_invalidates_old_projection(): void
    {
        $this->projection();
        $this->snapshot();
        $this->expectExceptionMessage('RECON_SNAPSHOT_STALE');
        $this->projection();
    }

    public function test_sync_in_progress_blocks_even_a_warm_projection(): void
    {
        $this->projection();
        $pending = \App\Models\SapSyncRun::findOrFail($this->sap->sap_sync_run_id)->replicate();
        $pending->id = (string) \Illuminate\Support\Str::uuid();
        $pending->idempotency_key = hash('sha256', (string) \Illuminate\Support\Str::uuid());
        $pending->status = 'queued';
        $pending->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_STALE');
        $this->projection();
    }

    public function test_currency_mapping_change_cannot_reuse_an_old_projection(): void
    {
        $this->projection();
        config(['sap.local_currencies.'.$this->source->id => null]);
        $this->expectExceptionMessage('BANK_GL_CURRENCY_UNPROVEN');
        $this->projection();
    }

    public function test_immutable_row_guards_and_extra_row_cannot_silently_change_cached_evidence(): void
    {
        $this->projection();
        $row = SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->firstOrFail();
        try {
            DB::table('sap_snapshot_rows')->where('id', $row->id)->update(['version_hash' => str_repeat('0', 64)]);
            $this->fail('Original row update allowed');
        } catch (QueryException $e) { $this->assertSame('45000', $e->errorInfo[0]); }
        $extra = $row->replicate();
        $extra->source_key .= '-injected';
        $extra->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        $this->projection();
    }

    public function test_batched_capacity_is_fresh_after_approval_and_keeps_partial_amounts_exact(): void
    {
        $view = $this->projection();
        $engine = app(BankReconciliation::class);
        $case = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '75000']]));
        $this->assertSame('0.0000', $engine->glConsumedBatch($this->source->id, $view['lines'])['2:0']);
        $this->approvedCase($case);
        $this->assertSame($view['lines'], $this->projection()['lines']);
        $this->assertSame('75000.0000', $engine->glConsumedBatch($this->source->id, $view['lines'])['2:0']);
        $this->assertSame('75000.0000', $engine->bankConsumedBatch([$this->tx[0]->id, $this->tx[1]->id])[$this->tx[0]->id]);
        $this->assertSame('0.0000', $engine->bankConsumedBatch([$this->tx[1]->id])[$this->tx[1]->id]);
        $this->expectExceptionMessage('BANK_CAPACITY_EXCEEDED');
        app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000']]));
    }

    public function test_batched_capacity_authenticates_each_allocation_instead_of_summing_unproven_rows(): void
    {
        $case = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
        $snapshot = $this->approvedCase($case);
        BankAllocation::create(['id' => (string) \Illuminate\Support\Str::uuid(), 'bank_transaction_id' => $this->tx[0]->id, 'sap_data_source_id' => $this->source->id, 'reconciliation_snapshot_id' => $snapshot->id, 'journal_key' => '999', 'line_id' => 0, 'amount' => '1.0000', 'currency_code' => 'IDR']);
        $this->expectExceptionMessage('BANK_ALLOCATION_INTEGRITY');
        app(BankReconciliation::class)->bankConsumedBatch([$this->tx[0]->id]);
    }

    public function test_selected_transaction_must_belong_to_account_and_cutoff(): void
    {
        $this->actingAs($this->maker)->get($this->url(['bank_transaction_id' => $this->tx[1]->id, 'cutoff' => '2026-11-01']))->assertNotFound();
        $outsider = $this->actor('finance_staff');
        $this->actingAs($outsider)->get($this->url(['bank_transaction_id' => $this->tx[0]->id]))->assertForbidden();
    }
}
