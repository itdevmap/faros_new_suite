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
        foreach (config('faros.modules.bank.tabs') as $tab) {
            $response = $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk()
                ->assertSee('data-canonical-page="bank"', false)->assertDontSee('bank-preview-data')->assertDontSee('SIMULASI LOKAL')
                ->assertSeeInOrder(['v3-page-header ops-heading', 'data-bank-workspace-tabs', 'data-bank-tab-content="'.e($tab).'"'], false);
            $this->assertSame(1, substr_count($response->getContent(), 'data-bank-workspace-tabs'));
            if ($tab === 'Matching') {
                $response->assertSeeInOrder(['data-bank-workspace-tabs', 'data-bank-summary'], false);
            }
        }
        $this->assertSame($before, ReconciliationCase::count());
        Http::assertNothingSent();
    }

    public function test_monitoring_and_issue_queue_render_separate_views_and_only_search_scoped_tasks(): void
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

        $this->get('/workspace/bank?'.http_build_query(['tab' => 'Command Center'] + $scope))->assertOk()
            ->assertSee('data-bank-monitoring-table', false)->assertDontSee('data-bank-issues-table', false)
            ->assertDontSee('/bank/tasks/', false);
        $this->get('/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue',
            'issue_q' => substr($task->bank_transaction_id, 0, 12), 'issue_reason' => $task->reason_code] + $scope))->assertOk()
            ->assertSee('data-bank-issues-table', false)->assertDontSee('data-bank-monitoring-table', false)
            ->assertSee('id="bank-issue-'.$task->id.'"', false);
        $this->get('/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue', 'issue_q' => 'nonexistent test reference'] + $scope))->assertOk()
            ->assertSee('Tidak ada tugas rekonsiliasi sesuai filter')->assertDontSee('id="bank-issue-'.$task->id.'"', false);
    }

    public function test_guests_inactive_users_and_ungranted_users_cannot_read_bank_evidence(): void
    {
        $this->get('/workspace/bank')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/bank')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/workspace/bank?mode=preview')->assertForbidden()
            ->assertDontSee('bank-preview-data');
    }
}
