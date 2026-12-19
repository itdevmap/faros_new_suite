<?php

namespace Tests\Feature;

use App\Models\ReconciliationTask;
use App\Models\User;
use App\Services\Reconciliation\SmartBankMatching;
use Tests\Support\ReconciliationFixture;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\ReconciliationCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BankV3Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_bank_tabs_keep_scoped_workspace_without_creating_reconciliation_cases(): void
    {
        config(['v2.command_center' => true, 'v2.matching_workbench' => true]);
        $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker);
        $this->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect('/context');
        $before = ReconciliationCase::count();
        $tabs = ['Matching', 'Bank-to-GL', 'Selisih & Issue', 'Laporan'];
        $this->assertSame($tabs, config('faros.modules.bank.tabs'));
        $this->get('/workspace/bank')->assertOk()->assertSee('data-bank-tab-content="Matching"', false);
        foreach ($tabs as $tab) {
            $response = $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk()
                ->assertSee('data-canonical-page="bank"', false)->assertDontSee('bank-preview-data')->assertDontSee('SIMULASI LOKAL')
                ->assertSeeInOrder([
                    'v3-page-header ops-heading',
                    'data-bank-workspace-tabs',
                    '<span>Matching</span>', '<span>Bank-to-GL</span>', '<span>Temuan</span>', '<span>Laporan</span>',
                    'data-bank-tab-content="'.e($tab).'"',
                ], false);
            $this->assertSame(1, substr_count($response->getContent(), 'data-bank-workspace-tabs'));
            if ($tab === 'Matching') {
                $response->assertSeeInOrder(['data-bank-workspace-tabs', 'data-bank-summary'], false);
            }
            if ($tab === 'Bank-to-GL') {
                $response->assertSee('data-control-dialog="bank-transfer"', false)->assertSee('<dialog id="bank-transfer"', false)
                    ->assertSee('name="kind" value="transfer"', false);
            } else {
                $response->assertDontSee('id="bank-transfer"', false);
            }
        }
        $this->assertSame($before, ReconciliationCase::count());
        Http::assertNothingSent();
    }

    public function test_legacy_tabs_redirect_and_issue_panel_omits_existing_tasks(): void
    {
        config(['v2.command_center' => true, 'v2.matching' => true, 'v2.automatic_matching' => false]);
        $this->financeFixture();
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $matching->execute($run->id);
        $task = ReconciliationTask::where('bank_account_id', $this->account->id)->firstOrFail();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $scope = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'period_start' => '2026-10-31', 'period_end' => '2026-11-02', 'cutoff' => '2026-11-02'];

        foreach (['Command Center' => 'Matching', 'Transfer' => 'Bank-to-GL'] as $legacyTab => $currentTab) {
            $redirect = $this->get('/workspace/bank?'.http_build_query(['tab' => $legacyTab] + $scope))
                ->assertRedirect();
            $location = parse_url($redirect->headers->get('Location'));
            parse_str($location['query'], $query);
            $this->assertSame('/workspace/bank', $location['path']);
            $this->assertSame($currentTab, $query['tab']);
            $this->assertEquals($scope, array_intersect_key($query, $scope));
            $this->assertEquals($this->source->id, $query['source_id']);
            $this->assertSame($legacyTab === 'Transfer' ? 'bank-transfer' : null, $location['fragment'] ?? null);
        }
        $this->get('/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue',
            'issue_q' => substr($task->bank_transaction_id, 0, 12), 'issue_reason' => $task->reason_code] + $scope))->assertOk()
            ->assertSee('Temuan Rekonsiliasi Bank')->assertSee('invoice masih Open')->assertDontSee('Dokumen SAP belum terhubung')
            ->assertDontSee('data-bank-issues-table', false)->assertDontSee('data-bank-monitoring-table', false)
            ->assertDontSee('id="bank-issue-'.$task->id.'"', false);
        $this->assertTrue($task->fresh()->exists);
    }

    public function test_guests_inactive_users_and_ungranted_users_cannot_read_bank_evidence(): void
    {
        $this->get('/workspace/bank')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/bank')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/workspace/bank?mode=preview')->assertForbidden()
            ->assertDontSee('bank-preview-data');
    }
}
