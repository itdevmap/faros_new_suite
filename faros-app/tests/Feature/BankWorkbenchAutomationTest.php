<?php

namespace Tests\Feature;

use App\Models\{BankAllocation, BankMatchCurrent, BankMatchResult, BankMatchingRun, ReconciliationCase, ReconciliationSnapshot, ReconciliationTask};
use App\Services\Reconciliation\{BankMatchingAutomation, ReconciliationTasks, SmartBankMatching};
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankWorkbenchAutomationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        // These contracts exercise deliberately independent, non-covering publication windows.
        config(['sap.cumulative_period_enabled'=>false,'v2.matching'=>true,'v2.matching_workbench'=>true,'v2.command_center'=>true,'v2.automatic_matching'=>false]);
        $this->financeFixture();
        foreach ([1,2] as $i) { $this->objects['JournalEntries'][$i] += ['OriginalJournal'=>$i===1?'ttReceipt':'ttVendorPayment','Original'=>$i===1?20:30,'UseAutoStorno'=>'tNO','StornoDate'=>null]; }
        $this->objects['IncomingPayments'][0] += ['TransferAccount'=>'BANK_GL','TransferSum'=>'200000','DocNum'=>200];
        $this->objects['VendorPayments'] = [['DocEntry'=>30,'DocNum'=>300,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->sap = $this->snapshot($this->objects,'2026-10-20','2026-11-02');
        $role = app(SecurityAdministration::class)->role($this->admin,['code'=>'qa_wb_'.Str::lower(Str::random(8)),'label'=>'Synthetic bank automation authority','permissions'=>array_keys(config('security.permissions'))]);
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,true,true);
        config(['v2.automatic_matching'=>true]);
    }

    private function runAutomation(?string $cap = null)
    {
        $a = app(BankMatchingAutomation::class);
        $a->configure($this->maker,true,$cap);
        $run = $a->request($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed',$run->fresh()->status);
        return $run->fresh();
    }

    private function url(array $extra = []): string
    {
        return '/workspace/bank?'.http_build_query($extra+['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']);
    }

    public function test_workbench_queues_candidate_search_without_an_automation_policy(): void
    {
        $this->actingAs($this->maker)->get($this->url())->assertOk()
            ->assertSee('data-auto-enabled="0"', false)
            ->assertSee('Cari Kandidat SAP')
            ->assertSee('Pencarian kandidat SAP untuk mutasi ini belum selesai.');

        $this->post(route('bank.matching.store'), [
            'bank_account_id' => $this->account->id,
            'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02',
            'request_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $run = \App\Models\BankMatchingRun::where('bank_account_id', $this->account->id)->sole();
        $this->assertSame('queued', $run->status);
        $this->get($this->url())->assertOk()
            ->assertSee('data-search-run=', false)
            ->assertDontSee('Cari Ulang Kandidat SAP');

        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->get($this->url())->assertOk()
            ->assertSee('Cari Ulang Kandidat SAP')
            ->assertDontSee('Ajukan review alokasi');
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
    }

    public function test_widening_the_view_keeps_the_saved_review_candidate_without_requesting_another_run(): void
    {
        foreach ([1, 2] as $i) { $this->objects['JournalEntries'][$i]['Reference'] = 'NO_BANK_REFERENCE'; }
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $first = $this->runAutomation();
        $automation = app(BankMatchingAutomation::class);
        $automation->finalize($first->id);
        $other = $automation->request($this->maker, $this->account->id, $this->sap->id, '2026-11-01');
        app(SmartBankMatching::class)->execute($other->id);
        $automation->finalize($other->id);
        $tx = \App\Models\BankTransaction::where('bank_account_id', $this->account->id)->where('credit_amount', '>', '0')->sole();
        $saved = BankMatchCurrent::findOrFail($tx->id);
        $response = $this->actingAs($this->maker)->get($this->url([
            'bank_transaction_id' => $tx->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-02',
        ]))->assertOk()->assertSee('data-auto-need-request="0"', false)
            ->assertDontSee('Rekomendasi tersimpan perlu diperbarui')
            ->assertSee('data-bank-document-allocation', false)->assertSee('Simpan Alokasi');
        $this->assertFalse($response->viewData('workbench')['labels'][$tx->id]['stale']);
        $this->assertSame($saved->bank_match_result_id, $response->viewData('workbench')['result']->id);
        $this->assertSame('2026-11-01', $response->viewData('workbench')['evidenceCutoff']);
        $this->assertSame(2, BankMatchingRun::where('bank_account_id', $this->account->id)->count());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $candidate = $response->viewData('workbench')['candidates']->first();
        $this->assertTrue($candidate->payload['hard_constraints']['search_coverage_complete']);
    }

    public function test_narrowing_the_header_range_preserves_matched_status_and_bank_gl_pairs(): void
    {
        config(['v2.bank_async_display' => false]);
        $run = $this->runAutomation();
        $tx = $this->tx[0];
        $saved = BankMatchCurrent::findOrFail($tx->id);
        $this->assertSame('MATCHED', $saved->matching_status);
        $coveringSnapshot = $this->snapshot($this->objects, '2026-10-29', '2026-11-03');
        $this->actingAs($this->maker);

        foreach (['Matching', 'Bank-to-GL'] as $tab) {
            $before = $this->get($this->url(['tab' => $tab]))->assertOk();
            $dom = \Dom\HTMLDocument::createFromString($before->getContent(), LIBXML_NOERROR, 'UTF-8');
            $this->assertSame($run->sap_snapshot_id, $dom->querySelector('[data-workspace-period] input[name="snapshot_id"]')?->getAttribute('value'));
            $period = $this->post(route('context.period'), [
                'module' => 'bank', 'tab' => $tab, 'account_id' => $this->account->id,
                'snapshot_id' => $run->sap_snapshot_id, 'period_mode' => 'range', 'action' => 'apply',
                'from' => '2026-11-01', 'to' => '2026-11-01',
            ])->assertRedirect();
            $page = $this->getJson($period->headers->get('Location'))->assertOk()
                ->assertViewHas('snapshot', fn ($snapshot) => $snapshot->id === $run->sap_snapshot_id);
            if ($tab === 'Matching') {
                $counts = $page->viewData('bankSummary')['counts'];
                $this->assertSame(1, $counts['matched']);
                $this->assertSame(0, $counts['review']);
                $page->assertSee('data-auto-need-request="0"', false)
                    ->assertDontSee('Rekomendasi tersimpan perlu diperbarui');
                $this->assertSame('MATCHED', $page->viewData('workbench')['labels'][$tx->id]['code']);
            } else {
                $this->assertNull($page->viewData('error'));
                $trace = $page->viewData('bankGlAnalysis')['trace']['rows'];
                $this->assertSame(['provisional'], array_column($trace, 'status'));
                $this->assertSame(['2:0'], array_column(array_column($trace, 'gl'), 'key'));
            }
            if ($tab === 'Bank-to-GL' && ($directory = getenv('FAROS_BANK_PERIOD_VISUAL_DIR'))) {
                file_put_contents($directory.'/bank-to-gl.html', $page->getContent());
            }
        }

        $period = ['period_start' => '2026-11-01', 'period_end' => '2026-11-01'];
        $this->getJson($this->url($period + ['matching_status' => 'MATCHED']))->assertOk()
            ->assertViewHas('transactions', fn ($rows) => $rows->pluck('id')->all() === [$tx->id]);
        $this->getJson($this->url($period + ['matching_status' => 'NEEDS_REVIEW']))->assertOk()
            ->assertViewHas('transactions', fn ($rows) => $rows->total() === 0);
        $this->getJson($this->url($period + ['gl_key' => '2:0']))->assertOk()
            ->assertViewHas('transactions', fn ($rows) => $rows->pluck('id')->all() === [$tx->id]);
        $this->getJson($this->url($period + ['snapshot_id' => $coveringSnapshot->id]))->assertOk()
            ->assertSee('data-auto-need-request="0"', false)->assertDontSee('Rekomendasi tersimpan perlu diperbarui')
            ->assertViewHas('bankSummary', fn ($summary) => $summary['counts']['matched'] === 1 && $summary['counts']['review'] === 0);
        $this->assertSame($saved->content_hash, $saved->fresh()->content_hash);
        $this->assertSame(1, BankMatchingRun::where('bank_account_id', $this->account->id)->count());

        app(BankMatchingAutomation::class)->finalize($run->id);
        $this->getJson($this->url($period + ['tab' => 'Bank-to-GL']))->assertOk()
            ->assertViewHas('bankGlAnalysis', fn ($analysis) => array_column($analysis['trace']['rows'], 'status') === ['allocated']);
        if ($directory = getenv('FAROS_BANK_PERIOD_VISUAL_DIR')) {
            $completed = $this->getJson($this->url($period))->assertOk();
            file_put_contents($directory.'/matching.html', $completed->getContent());
        }
    }

    public function test_bank_gl_pairs_only_journals_inside_the_displayed_period(): void
    {
        config(['v2.bank_async_display' => false]);
        $this->objects['JournalEntries'][1]['ReferenceDate'] = '2026-11-02';
        $this->objects['IncomingPayments'][0]['DocDate'] = '2026-11-02';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $this->runAutomation();
        $period = ['period_start' => '2026-11-01', 'period_end' => '2026-11-01'];
        $this->actingAs($this->maker)->getJson($this->url($period))->assertOk()
            ->assertViewHas('workbench', fn ($workbench) => $workbench['labels'][$this->tx[0]->id]['code'] === 'MATCHED')
            ->assertSee('data-auto-need-request="0"', false);
        $this->getJson($this->url($period + ['tab' => 'Bank-to-GL']))->assertOk()
            ->assertViewHas('bankGlAnalysis', fn ($analysis) => $analysis['paired_bank_count'] === 0
                && array_column($analysis['trace']['rows'], 'status') === ['bank_only']);
        $this->getJson($this->url(['tab' => 'Bank-to-GL']))->assertOk()
            ->assertViewHas('bankGlAnalysis', fn ($analysis) => $analysis['paired_bank_count'] === 2);
    }

    public function test_bank_gl_rechecks_matching_policy_when_returning_to_the_same_period(): void
    {
        config(['v2.bank_async_display' => false]);
        $this->runAutomation();
        $url = $this->url(['tab' => 'Bank-to-GL', 'period_start' => '2026-11-01', 'period_end' => '2026-11-02']);
        $this->actingAs($this->maker)->getJson($url)->assertOk()
            ->assertViewHas('bankGlAnalysis', fn ($analysis) => $analysis['paired_bank_count'] === 2);

        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker, true);

        $this->getJson($url)->assertOk()->assertViewHas('bankGlAnalysis', fn ($analysis) =>
            $analysis['paired_bank_count'] === 0 && $analysis['matching_reasons'] === ['STALE_ANALYSIS' => 2]);
    }

    public function test_returning_context_does_not_refresh_finalized_financial_decisions(): void
    {
        $first = $this->runAutomation();
        $automation = app(BankMatchingAutomation::class);
        $automation->finalize($first->id);
        $case = ReconciliationCase::where('company_id', $this->company->id)->sole();
        $workflow = app(\App\Services\Reconciliation\ReconciliationWorkflow::class);
        $workflow->transition($this->reviewer, $case->id, 'review', $case->version);
        $workflow->transition($this->approver, $case->id, 'approve', $case->fresh()->version);
        $before = BankAllocation::where('sap_data_source_id', $this->source->id)->count();
        $other = $automation->request($this->maker, $this->account->id, $this->sap->id, '2026-11-01');
        app(SmartBankMatching::class)->execute($other->id);
        $automation->finalize($other->id);
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('data-auto-need-request="0"', false);
        $this->assertSame($before, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame(2, BankMatchCurrent::where('bank_account_id', $this->account->id)->where('workflow_status', 'FINALIZED')->count());
    }

    public function test_exact_unique_submits_once_for_independent_review_without_publication(): void
    {
        $run = $this->runAutomation();
        $a = app(BankMatchingAutomation::class);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $a->finalize($run->id);
        $case = ReconciliationCase::where('company_id',$this->company->id)->sole();
        $this->assertSame('submitted',$case->status);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,ReconciliationSnapshot::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame('completed',$a->state($run->id)['status']);
        $a->finalize($run->id);
        $this->assertSame(1, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,BankMatchCurrent::where('bank_account_id',$this->account->id)->where('workflow_status','FINALIZED')->count());
        $this->assertSame($run->id,$a->request($this->maker,$this->account->id,$this->sap->id,'2026-11-02')->id);
    }

    public function test_missing_reference_stays_review_and_is_not_auto_approved(): void
    {
        $this->objects['JournalEntries'][1]['Reference']='DIFFERENT_REFERENCE';
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');
        $run=$this->runAutomation();app(BankMatchingAutomation::class)->finalize($run->id);
        $this->assertSame('NEEDS_REVIEW',BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        $this->assertSame(0,BankAllocation::where('bank_transaction_id',$this->tx[0]->id)->count());
        $this->assertSame(0,BankAllocation::where('bank_transaction_id',$this->tx[1]->id)->count());
    }

    public function test_ambiguous_exact_candidates_are_never_automatically_approved(): void
    {
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=21;$this->objects['JournalEntries'][]=$copy;
        $payment=$this->objects['IncomingPayments'][0];$payment['DocEntry']=21;$this->objects['IncomingPayments'][]=$payment;
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$run=$this->runAutomation();app(BankMatchingAutomation::class)->finalize($run->id);
        $this->assertSame('READY_FOR_REVIEW',BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
        $this->assertSame(0,BankAllocation::where('bank_transaction_id',$this->tx[0]->id)->count());
        $this->actingAs($this->maker)->get($this->url(['bank_transaction_id'=>$this->tx[0]->id]))->assertOk()
            ->assertDontSee('Rekomendasi Kandidat SAP')->assertSee('Hasil Alokasi SAP')->assertSee('Seluruh sisa mutasi tertutup.')->assertDontSee('Ajukan review alokasi');
    }

    public function test_hold_blocks_finalization_without_releasing_or_approving(): void
    {
        $run=$this->runAutomation();$task=ReconciliationTask::where('bank_transaction_id',$this->tx[0]->id)->sole();
        app(ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        try { app(BankMatchingAutomation::class)->finalize($run->id);$this->fail('Hold ignored'); }
        catch(DomainException $e){$this->assertContains($e->getMessage(),['BANK_MATCH_ON_HOLD','BANK_TASK_ON_HOLD']);}
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame('ON_HOLD',BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
    }

    public function test_disable_or_reconfigure_policy_invalidates_queued_approval(): void
    {
        $run=$this->runAutomation();app(BankMatchingAutomation::class)->configure($this->maker,false);
        $this->expectExceptionMessage('BANK_AUTOMATION_POLICY_CHANGED');app(BankMatchingAutomation::class)->finalize($run->id);
    }

    public function test_revoked_stage_authority_cannot_be_replaced_by_a_saved_directive(): void
    {
        $run = $this->runAutomation();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(BankMatchingAutomation::class)->finalize($run->id);
    }

    public function test_maximum_is_applied_per_transaction_and_unlimited_policy_has_no_company_allowlist(): void
    {
        $run=$this->runAutomation('100000');$a=app(BankMatchingAutomation::class);$a->finalize($run->id);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame('all_companies_and_sources',$a->policy()['definition']['scope']);
        $this->assertArrayNotHasKey('company_ids',$a->policy()['definition']);
        $this->assertArrayNotHasKey('source_ids',$a->policy()['definition']);
    }

    public function test_authority_depends_on_company_scope_and_grants(): void
    {
        $this->runAutomation();
        $this->assertTrue(app(BankMatchingAutomation::class)->available($this->source->id));
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->assertFalse(app(BankMatchingAutomation::class)->available($this->source->id));
    }

    public function test_workbench_renders_statuses_detail_recommendations_and_filters_with_no_get_writes(): void
    {
        $this->objects['Invoices'] = [['DocEntry'=>10,'DocNum'=>92600010,'DocDate'=>'2026-10-31','DocCurrency'=>'IDR','CardCode'=>'TEST_CUSTOMER','Cancelled'=>'tNO']];
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $run=$this->runAutomation();$this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('data-bank-workbench',false)->assertSee('Detail Mutasi Bank')->assertSee('Matched')->assertDontSee('Rekomendasi Kandidat SAP')->assertSee('Hasil Alokasi SAP')->assertSee('Relasi Dokumen SAP')->assertSee('Total alokasi')->assertSee('Sisa mutasi')->assertDontSee('@include(');
        $this->get($this->url(['bank_transaction_id'=>$this->tx[0]->id]))->assertOk()->assertSee('Invoice AR #92600010')->assertDontSee('DocEntry #10')->assertDontSee('Rekomendasi Kandidat SAP');
        $this->get($this->url(['bank_transaction_id'=>$this->tx[0]->id,'candidate_page'=>2,'all_candidates'=>1]))->assertOk()->assertSee('Invoice AR #92600010');
        $this->get($this->url(['matching_status'=>'UNMATCHED']))->assertOk()->assertSee('Tidak ada mutasi dalam filter ini.');
        $this->get($this->url(['matching_status'=>'MATCHED','per_page'=>25]))->assertOk()->assertSee('data-transaction-status="MATCHED"',false);
        $this->assertSame(0,ReconciliationCase::where('company_id',$this->company->id)->count());
        $this->getJson('/bank/matching-runs/'.$run->id)->assertOk()->assertJsonPath('automation.status','queued');
    }

    public function test_automatic_endpoint_enforces_source_revision_and_company_rights(): void
    {
        app(BankMatchingAutomation::class)->configure($this->maker,true);
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id]);
        $input=['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02'];
        $this->postJson('/bank/automation/request',$input+['_source_revision'=>'stale'])->assertConflict();
        $revision=session(\App\Services\GlobalSourceContext::KEY)['revision'];
        $this->postJson('/bank/automation/request',$input+['_source_revision'=>$revision])->assertOk()->assertJsonStructure(['id','status_url','source_revision']);
        $this->actingAs($this->admin)->post('/context/source',['source_choice'=>'sap:'.$this->source->id]);
        $adminRevision=session(\App\Services\GlobalSourceContext::KEY)['revision'];
        $this->postJson('/bank/automation/request',$input+['_source_revision'=>$adminRevision])->assertForbidden();
    }

    public function test_changed_source_is_refused_before_any_automatic_case_or_allocation(): void
    {
        $run=$this->runAutomation();$this->source->increment('version');
        try { app(BankMatchingAutomation::class)->finalize($run->id);$this->fail('Changed source accepted'); }
        catch(DomainException $e){$this->assertSame('BANK_MATCH_SOURCE_CHANGED',$e->getMessage());}
        $this->assertSame(0,ReconciliationCase::where('company_id',$this->company->id)->count());
    }

    public function test_human_returned_case_is_never_resumed_into_automatic_approval(): void
    {
        $run=$this->runAutomation();$a=app(BankMatchingAutomation::class);$ids=BankMatchResult::where('bank_matching_run_id',$run->id)->pluck('id')->all();sort($ids);
        $key=\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros-auto-case:'.$run->id.':'.$a->policy()['event']->id.':'.implode(',',$ids))->toString();
        $case=app(SmartBankMatching::class)->accept($this->maker,$ids,$key);$w=app(\App\Services\Reconciliation\ReconciliationWorkflow::class);$w->transition($this->maker,$case->id,'submit',$case->version);$case->refresh();$w->transition($this->reviewer,$case->id,'return',$case->version);
        $this->expectExceptionMessage('BANK_AUTOMATION_HUMAN_DECISION');$a->finalize($run->id);
    }

    public function test_global_directive_covers_a_second_company_only_after_current_company_grants(): void
    {
        app(BankMatchingAutomation::class)->configure($this->maker,true);
        $company=app(SecurityAdministration::class)->company($this->admin,['company_code'=>'QA_AUTO_'.Str::upper(Str::random(6)),'company_name'=>'Synthetic second automation company']);
        $source=app(\App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_AUTO_SECOND','base_url'=>'https://erp.example.invalid:50000/b1s/v2','credential_reference'=>'QA_AUTO_SECOND']);
        $this->assertFalse(app(BankMatchingAutomation::class)->available($source->id));
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$company->id,true,true);
        $this->assertTrue(app(BankMatchingAutomation::class)->available($source->id));
        $this->assertTrue(app(BankMatchingAutomation::class)->available($this->source->id));
    }

    public function test_publication_queues_matching_without_opening_the_workbench(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse($this->sap->captured_at, 'UTC'));
        try {
            $latest = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        } finally {
            $this->travelBack();
        }
        $this->assertSame($this->sap->captured_at, $latest->captured_at);
        $a=app(BankMatchingAutomation::class);$a->configure($this->maker,true);
        (new \App\Jobs\ProcessBankAutomationPublication($this->source->id,$this->account->id))->handle();
        $run=\App\Models\BankMatchingRun::where('bank_account_id',$this->account->id)->sole();
        $this->assertSame('queued',$run->status);
        $this->assertSame($latest->id, $run->sap_snapshot_id);
        $this->assertSame($this->maker->id,$run->actor_id);
        $this->assertSame('queued',$a->state($run->id)['status']);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\MatchBankAccount::class);
    }

    public function test_busy_account_is_awaited_without_exposing_or_approving_another_scope(): void
    {
        $a=app(BankMatchingAutomation::class);$a->configure($this->maker,true);
        $pending=$a->request($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        $this->actingAs($this->maker)->postJson('/bank/automation/request',['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-01'])->assertOk()->assertJsonPath('wait_only',true)->assertJsonPath('id',$pending->id);
        $this->assertSame(1,\App\Models\BankMatchingRun::where('bank_account_id',$this->account->id)->count());
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_off_page_selected_review_transaction_remains_the_manual_allocation_target(): void
    {
        $this->objects['JournalEntries'][1]['Reference']='DIFFERENT_REFERENCE';
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');
        $this->runAutomation();
        $tx=\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->where('credit_amount','>','0')->sole();
        $this->actingAs($this->maker)->get($this->url(['page'=>2,'bank_transaction_id'=>$tx->id]))->assertOk()->assertSee('data-bank-document-allocation',false)->assertSee('data-bank="'.$tx->id.'"',false)->assertSee('data-bank-remaining="200000.0000"',false);
        $this->assertSame(0,ReconciliationCase::where('company_id',$this->company->id)->count());
    }

    public function test_score_breakdown_uses_authenticated_run_weights_after_a_new_rule_is_published(): void
    {
        $rules=app(\App\Services\Reconciliation\BankMatchingRules::class);
        $rule=$rules->draft($this->admin,$this->source->id,['weights'=>['amount'=>50,'reference'=>20,'relationship'=>20,'date'=>10,'business_partner'=>0]]);
        $rules->publish($this->approver,$rule->id);
        $this->objects['JournalEntries'][1]['Reference']='DIFFERENT_REFERENCE';
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$this->runAutomation();
        $next=$rules->draft($this->admin,$this->source->id,['weights'=>\App\Services\Reconciliation\BankMatchingRules::DEFAULT_WEIGHTS]);$rules->publish($this->approver,$next->id);
        $tx=\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->where('credit_amount','>','0')->sole();
        $response=$this->actingAs($this->maker)->get($this->url(['bank_transaction_id'=>$tx->id]));
        $response->assertOk()->assertSee('Rincian skor 80/100')->assertSee('Tidak ada nilai ambang skor untuk approval');
        $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame('50',$xpath->query('//tr[@data-score-component="amount"]/td')->item(1)->textContent);
        $this->assertSame('50',$xpath->query('//tr[@data-score-component="amount"]/td')->item(2)->textContent);
        $this->assertSame(0,ReconciliationCase::where('company_id',$this->company->id)->count());
    }
}
