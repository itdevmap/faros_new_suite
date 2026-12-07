<?php

namespace Tests\Feature;

use App\Models\{ArAnalysisRun, ArDocumentResult, BankAccount, CashSnapshot, CashWorkflow, User};
use App\Services\{AuditTrailService, SecurityAdministration};
use App\Services\Reconciliation\ArAnalysis;
use App\Services\WorkingCapital\{ArReceiptPlanning, CashEvidence};
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Http};
use Tests\Support\{ArFixture, ReconciliationFixture};
use Tests\TestCase;

class ArReceiptPlanningTest extends TestCase
{
    use DatabaseTransactions, ArFixture, ReconciliationFixture;

    private ArAnalysisRun $run;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-22 10:00:00 Asia/Jakarta');
        CarbonImmutable::setTestNow('2026-11-22 10:00:00 Asia/Jakarta');
        $this->financeFixture();
        $o = $this->unresolvedAr($this->arObjects());
        $o['Invoices'][0]['PaidToDate'] = '150000';
        $o['Invoices'][0]['NumberOfInstallments'] = 1;
        $o['Invoices'][0]['DocumentStatus'] = 'bost_Open';
        $o['Invoices'][0]['DocNum'] = 'SYNTHETIC-10';
        unset($o['Invoices'][0]['UpdateDate']);
        $this->sap = $this->snapshot($o);
        $this->run = $this->analyze();
        Http::fake(); // Count only checklist requests, after synthetic source fixture setup.
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function analyze(): ArAnalysisRun
    {
        $r = app(ArAnalysis::class)->request($this->maker, ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->sap->period_end,
            'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
        app(ArAnalysis::class)->execute($r->id);
        return $r->fresh();
    }

    private function input(array $changes = []): array
    {
        return array_replace(['bank_account_id' => (string) $this->account->id, 'week_start' => '2026-11-23',
            'run_id' => $this->run->id, 'request_key' => (string) Str::uuid(),
            'selected' => [ArDocumentResult::where('ar_analysis_run_id', $this->run->id)->where('family', 'Invoices')->value('id')]], $changes);
    }

    private function url(array $changes = []): string
    {
        return '/workspace/working-capital?'.http_build_query(array_replace(['legacy_workflow'=>1,'mode' => 'operational', 'company' => (string) $this->company->id,
            'environment' => 'Testing', 'bank_account_id' => $this->account->id, 'cutoff' => '2026-11-15', 'tab' => 'Rencana AR'], $changes));
    }

    private function reject(callable $fn, string $reason): void
    {
        try { $fn(); $this->fail('Expected '.$reason); } catch (DomainException $e) { $this->assertSame($reason, $e->getMessage()); }
    }

    public function test_read_uses_authenticated_native_outstanding_even_without_bank_cutoff_or_approved_review(): void
    {
        $r = app(ArReceiptPlanning::class)->read($this->maker, $this->account->id);
        $this->assertSame('2026-11-23', $r['week_start']);
        $this->assertSame('2026-11-29', $r['week_end']);
        $this->assertSame('50000.0000', $r['items'][0]['amount']);
        $this->assertSame('2026-11-02', $r['source_cutoff']);
        $this->assertNull(ArDocumentResult::whereKey($r['items'][0]['result_id'])->value('open_amount'));
        $this->assertTrue($r['can_submit']);
        Http::assertNothingSent();
    }

    public function test_one_click_submission_server_owned_amount_audit_encryption_and_idempotent_retry(): void
    {
        $before = [CashSnapshot::count(), DB::table('cash_plan_lines')->count(), DB::table('bank_allocations')->count()];
        $d = $this->input(['amount' => '9999999999', 'status' => 'approved', 'note' => '<script>SYNTHETIC</script>']);
        $svc = app(ArReceiptPlanning::class); $w = $svc->submit($this->maker, $d);
        $this->assertSame('submitted', $w->status);
        $this->assertSame(2, $w->version);
        $this->assertSame('50000.0000', $w->payload['data']['amount']);
        $this->assertTrue($w->payload['data']['planning_only']);
        $this->assertSame($w->id, $svc->submit($this->maker, $d)->id);
        app(CashEvidence::class)->workflow($w);
        $event = \App\Models\AuditEvent::where('entity_id', $w->id)->where('action', 'cash.transitioned')->sole();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        $this->assertStringNotContainsString('SYNTHETIC', DB::table('cash_workflows')->where('id', $w->id)->value('payload'));
        $this->assertSame($before, [CashSnapshot::count(), DB::table('cash_plan_lines')->count(), DB::table('bank_allocations')->count()]);
        $this->assertNull($w->approver_id);
        Http::assertNothingSent();
    }

    public function test_http_checkbox_submission_and_history_escape_customer_note_without_financial_approval(): void
    {
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('Checklist Rencana Penerimaan AR')->assertSee('data-ar-invoice', false)->assertSee('50.000');
        $this->from($this->url())->post('/capital/ar-plans', $this->input(['note' => '<script>alert(1)</script>']))->assertRedirect()->assertSessionHas('status');
        $w = CashWorkflow::where('kind', ArReceiptPlanning::KIND)->where('company_id', $this->company->id)->sole();
        $this->get($this->url())->assertOk()->assertSee('Revisi 1')->assertSee('Diajukan')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        foreach (['submit', 'review', 'approve'] as $action) {
            $this->post('/capital/cases/'.$w->id.'/'.$action, ['version' => 2])->assertNotFound();
        }
        $this->assertSame('submitted', $w->fresh()->status);
    }

    public function test_same_week_new_revision_replaces_selection_and_stale_parallel_base_is_refused(): void
    {
        $svc = app(ArReceiptPlanning::class); $d = $this->input(); $first = $svc->submit($this->maker, $d);
        $this->reject(fn () => $svc->submit($this->maker, $this->input()), 'AR_PLAN_REVISION_STALE');
        $second = $svc->submit($this->maker, $this->input(['base_id' => $first->id]));
        $this->assertSame(2, $second->revision);
        $this->assertSame($first->id, $second->revision_of_id);
        $this->assertSame($first->payload, $first->fresh()->payload);
        $this->assertSame($second->id, $svc->read($this->maker, $this->account->id)['latest_id']);
        $this->reject(fn () => $svc->submit($this->maker, $this->input(['base_id' => $first->id])), 'AR_PLAN_REVISION_STALE');
    }

    public function test_duplicate_empty_and_oversized_selections_are_rejected_by_server(): void
    {
        $this->actingAs($this->maker);
        foreach ([[], array_fill(0, 2, $this->input()['selected'][0]), array_fill(0, 101, (string) Str::uuid())] as $ids) {
            $this->from($this->url())->post('/capital/ar-plans', $this->input(['selected' => $ids]))->assertSessionHasErrors();
        }
        $this->assertSame(0, CashWorkflow::where('kind', ArReceiptPlanning::KIND)->where('company_id', $this->company->id)->count());
    }

    public function test_only_next_iso_week_allowed_including_monday_rollover(): void
    {
        $svc = app(ArReceiptPlanning::class);
        $this->reject(fn () => $svc->submit($this->maker, $this->input(['week_start' => '2026-11-16'])), 'AR_PLAN_NEXT_WEEK_REQUIRED');
        $this->reject(fn () => $svc->submit($this->maker, $this->input(['week_start' => '2026-11-24'])), 'AR_PLAN_NEXT_WEEK_REQUIRED');
        CarbonImmutable::setTestNow('2026-11-23 00:01:00 Asia/Jakarta');
        $this->assertSame('2026-11-30', $svc->nextWeek());
        $this->reject(fn () => $svc->submit($this->maker, $this->input()), 'AR_PLAN_NEXT_WEEK_REQUIRED');
    }

    public function test_noninvoice_unknown_foreign_and_paid_or_cancelled_ids_cannot_be_submitted(): void
    {
        $svc = app(ArReceiptPlanning::class);
        $payment = ArDocumentResult::where('ar_analysis_run_id', $this->run->id)->where('family', 'IncomingPayments')->value('id');
        foreach ([$payment, (string) Str::uuid()] as $id) {
            $this->reject(fn () => $svc->submit($this->maker, $this->input(['selected' => [$id]])), 'AR_PLAN_SELECTION_CHANGED');
        }
        $o = $this->arObjects(); unset($o['Invoices'][0]['UpdateDate']); $o['Invoices'][0]['PaidToDate'] = '200000';
        $this->sap = $this->snapshot($o); $this->run = $this->analyze();
        $this->assertSame(0, $svc->read($this->maker, $this->account->id)['rows']->total());
        $this->reject(fn () => $svc->submit($this->maker, $this->input()), 'AR_PLAN_INVOICE_INELIGIBLE');
    }

    public function test_newer_pending_analysis_blocks_old_run_without_fallback(): void
    {
        app(ArAnalysis::class)->request($this->maker, ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->sap->period_end,
            'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
        $svc = app(ArReceiptPlanning::class);
        $this->reject(fn () => $svc->read($this->maker, $this->account->id), 'AR_PLAN_ANALYSIS_UNAVAILABLE');
        $this->reject(fn () => $svc->submit($this->maker, $this->input()), 'AR_PLAN_ANALYSIS_UNAVAILABLE');
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('Daftar AR belum tersedia');
    }

    public function test_tampered_index_or_proposal_state_fails_closed(): void
    {
        $w = app(ArReceiptPlanning::class)->submit($this->maker, $this->input());
        $w->update(['status' => 'reviewed', 'version' => 3]);
        $this->reject(fn () => app(ArReceiptPlanning::class)->read($this->maker, $this->account->id), 'CASH_WORKFLOW_STATE_INTEGRITY');
    }

    public function test_guest_ungranted_and_revoked_planning_rights_cannot_submit(): void
    {
        $this->post('/capital/ar-plans', $this->input())->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->post('/capital/ar-plans', $this->input())->assertForbidden();
        $this->actingAs($this->admin)->post('/capital/ar-plans', $this->input())->assertForbidden();
        DB::table('user_company_access')->where('user_id', $this->maker->id)->where('company_id', $this->company->id)->update(['can_view' => false]);
        $this->actingAs($this->maker)->post('/capital/ar-plans', $this->input())->assertForbidden();
        $this->assertSame(0, CashWorkflow::where('kind', ArReceiptPlanning::KIND)->where('company_id', $this->company->id)->count());
    }

    public function test_current_source_replacement_requires_reselecting_and_wrong_currency_has_no_fallback(): void
    {
        $original = $this->input(); $this->run = $this->analyze();
        $svc = app(ArReceiptPlanning::class);
        $this->reject(fn () => $svc->submit($this->maker, $original), 'AR_PLAN_SELECTION_CHANGED');
        $this->account->update(['currency_code' => 'USD']);
        $this->reject(fn () => $svc->read($this->maker, $this->account->id), 'AR_PLAN_ANALYSIS_UNAVAILABLE');
    }

    public function test_server_search_pagination_preserves_explicit_selection_and_get_does_not_submit(): void
    {
        $d = $this->input(); $before = CashWorkflow::count(); $svc = app(ArReceiptPlanning::class);
        $r = $svc->read($this->maker, $this->account->id, ['ar_search' => 'not-found', 'ar_selected' => $d['selected']]);
        $this->assertSame(0, $r['rows']->total());
        $this->assertSame($d['selected'], array_column($r['selected'], 'result_id'));
        $this->assertSame(1, $svc->read($this->maker, $this->account->id, ['ar_search' => 'SYNTHETIC-10'])['rows']->total());
        $this->assertSame($before, CashWorkflow::count());
        Http::assertNothingSent();
    }

    public function test_same_invoice_cannot_be_planned_twice_for_other_receiving_accounts(): void
    {
        $svc = app(ArReceiptPlanning::class); $first = $svc->submit($this->maker, $this->input());
        $other = $this->account->replicate(); $other->gl_account = 'OTHER_BANK_GL';
        $other->account_hash = hash('sha256', 'synthetic-other-account'); $other->last_four = '9999'; $other->save();
        $this->reject(fn () => $svc->submit($this->maker, $this->input(['bank_account_id' => $other->id])), 'AR_PLAN_ALREADY_SELECTED');
        $this->assertSame(1, CashWorkflow::where('kind', ArReceiptPlanning::KIND)->where('company_id', $this->company->id)->count());
        $this->assertSame('50000.0000', $first->payload['data']['amount']);
    }

    public function test_global_source_revision_and_preview_guards_apply_to_new_submission_route(): void
    {
        $context = app(\App\Services\GlobalSourceContext::class)->select($this->maker, 'sap:'.$this->source->id, $this->company->id);
        $this->actingAs($this->maker)->withSession([\App\Services\GlobalSourceContext::KEY => $context]);
        $this->post('/capital/ar-plans', $this->input())->assertStatus(409);
        $this->post('/capital/ar-plans', $this->input(['_source_revision' => $context['revision'], 'environment' => 'Production']))->assertStatus(409);
        $this->post('/capital/ar-plans', $this->input(['_source_revision' => $context['revision']]))->assertRedirect()->assertSessionHas('status');
        $w = CashWorkflow::where('kind', ArReceiptPlanning::KIND)->where('company_id', $this->company->id)->sole();
        $this->get($this->url(['case_id' => $w->id]))->assertNotFound();
        $preview = app(\App\Services\GlobalSourceContext::class)->select($this->maker, 'preview', null);
        $this->withSession([\App\Services\GlobalSourceContext::KEY => $preview])->post('/capital/ar-plans', $this->input())->assertStatus(409);
    }

    public function test_idempotency_key_cannot_be_reused_for_different_selection_note(): void
    {
        $svc = app(ArReceiptPlanning::class); $d = $this->input(); $svc->submit($this->maker, $d);
        $this->reject(fn () => $svc->submit($this->maker, array_replace($d, ['note' => 'changed'])), 'CASH_IDEMPOTENCY_CONFLICT');
    }

    public function test_cancelled_and_unknown_balances_never_become_selectable(): void
    {
        foreach (['cancelled', 'unknown'] as $mode) {
            $o = $this->arObjects(); unset($o['Invoices'][0]['UpdateDate']);
            $o['Invoices'][0]['DocumentStatus'] = 'bost_Open'; $o['Invoices'][0]['PaidToDate'] = '0';
            if ($mode === 'cancelled') { $o['Invoices'][0]['Cancelled'] = 'tYES'; }
            else { unset($o['Invoices'][0]['PaidToDate']); }
            $this->sap = $this->snapshot($o); $this->run = $this->analyze();
            $this->assertSame(0, app(ArReceiptPlanning::class)->read($this->maker, $this->account->id)['rows']->total());
            $this->reject(fn () => app(ArReceiptPlanning::class)->submit($this->maker, $this->input()), 'AR_PLAN_INVOICE_INELIGIBLE');
        }
    }
}
