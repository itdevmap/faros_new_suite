<?php

namespace Tests\Feature;

use App\Models\{BankAllocation, BankMatchCurrent, ReconciliationCase};
use App\Models\ReconciliationBatch;
use App\Models\ReconciliationBatchItem;
use App\Services\Reconciliation\{BankAllocationDocuments, BankIssueSnapshot, BankReconciliation, ReconciliationBatches, ReconciliationWorkflow, SnapshotEvidence};
use App\Services\{AuditTrailService, SecurityAdministration};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankMultipleAllocationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->objects['JournalEntries'][1] += ['OriginalJournal' => 'ttReceipt', 'Original' => 20];
        $this->objects['IncomingPayments'][0] += ['DocNum' => 1200];
        $this->objects['IncomingPayments'][0]['PaymentInvoices'] = [
            ['DocEntry' => 10, 'InvoiceType' => 'it_Invoice', 'SumApplied' => '120000', 'InstallmentId' => 0],
            ['DocEntry' => 11, 'InvoiceType' => 'it_Invoice', 'SumApplied' => '80000', 'InstallmentId' => 0],
        ];
        $this->objects['Invoices'] = [];
        foreach ([10, 11] as $id) {
            $this->objects['Invoices'][] = ['DocEntry' => $id, 'DocNum' => 12000 + $id, 'DocDate' => '2026-10-31', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO', 'DocTotal' => $id === 10 ? '120000' : '80000'];
        }
        $this->sap = $this->snapshot($this->objects);
        config(['v2.matching_workbench' => true, 'v2.matching' => true, 'v2.automatic_approval' => false]);
    }

    private function rows(): array
    {
        $e = app(SnapshotEvidence::class)->readFinancial($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        return app(BankAllocationDocuments::class)->index($e, $this->account, app(BankReconciliation::class)->lines($e, $this->account, '2026-11-02'), '2026-11-02');
    }

    private function input(array $rows): array
    {
        return ['kind' => 'matching', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(), 'allocation_bank_transaction_id' => $this->tx[0]->id, 'document_allocations' => array_map(fn ($r) => ['document_id' => $r['id'], 'amount' => $r['amount']], $rows)];
    }

    private function children(): array { return array_values(array_filter($this->rows(), fn ($r) => $r['role'] === 'child')); }

    public function test_two_invoice_checkboxes_aggregate_one_cash_leg_and_keep_signed_evidence_through_approval(): void
    {
        $w = app(ReconciliationWorkflow::class); $input = $this->input($this->children());
        $c = $w->createBank($this->maker, $input);
        $this->assertCount(1, $c->payload['allocations']);
        $this->assertCount(2, $c->payload['document_evidence']);
        $this->assertSame('200000.0000', $c->payload['allocations'][0]['amount']);
        $this->assertSame('0.0000', $c->payload['remaining'][$this->tx[0]->id]);
        $this->assertSame('MATCHED', BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        $this->assertSame('DRAFT', BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'tab' => 'Matching', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'bank_transaction_id' => $this->tx[0]->id, 'case_id' => $c->id,
        ]))->assertOk()->assertDontSee('Review alokasi manual')->assertSee('data-bank-allocation-status', false);
        $this->assertSame($c->id, $w->createBank($this->maker, $input)->id);
        $snapshot = $this->approvedCase($c);
        $this->assertSame(1, BankAllocation::where('reconciliation_snapshot_id', $snapshot->id)->count());
        $this->assertCount(2, $snapshot->payload['document_evidence']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_visible_invoice_dialogs_share_a_verified_bank_payment_trace_without_exposing_other_payments(): void
    {
        $payment = collect($this->rows())->first(fn ($row) => $row['type'] === 'IP');
        $snapshot = $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, $this->input([$payment])));
        // Both invoice dialogs keep their bank trace when they share the same payment.
        $documents = collect(['invoice-a', 'invoice-b', 'unrelated'])->map(fn ($id) =>
            (object) ['id' => $id, 'ar_analysis_run_id' => 'verified-run']);
        $page = ['rows' => new \Illuminate\Pagination\LengthAwarePaginator($documents, 3, 8),
            'runs' => [(object) ['id' => 'verified-run', 'company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id]],
            'selected' => null, 'selectedData' => null, 'cutoff' => '2026-11-02',
            'rowData' => $documents->mapWithKeys(fn ($document) => [$document->id => [
                'family' => 'Invoices', 'applications' => [['kind' => 'payment', 'source_key' => $document->id === 'unrelated' ? '999' : '20']],
            ]])->all()];
        $traces = app(\App\Services\Reconciliation\InvoiceBankTrace::class)->forPage('ar', $this->maker, $page);
        $this->assertEqualsCanonicalizing(['invoice-a', 'invoice-b'], array_keys($traces));
        foreach ($traces as $trace) {
            $this->assertCount(1, $trace);
            $this->assertSame($snapshot->id, $trace[0]['snapshot_id']);
        }
        DB::table('user_company_access')->where('user_id', $this->maker->id)->update(['can_view' => false]);
        $this->assertSame([], app(\App\Services\Reconciliation\InvoiceBankTrace::class)->forPage('ar', $this->maker, $page));
    }

    public function test_parent_payment_and_invoice_children_cannot_count_the_same_cash_twice(): void
    {
        $rows = $this->children();
        $rows[] = collect($this->rows())->first(fn ($r) => $r['type'] === 'IP');
        $this->expectExceptionMessage('BANK_DOCUMENT_DUPLICATE_CASH_LEG');
        app(ReconciliationWorkflow::class)->createBank($this->maker, $this->input($rows));
    }

    public function test_duplicate_unknown_and_over_capacity_document_inputs_fail_without_creating_cases(): void
    {
        $children = $this->children();
        $matrix = [$this->input([$children[0], $children[0]]), $this->input([$children[0]]), $this->input([$children[0]])];
        $matrix[1]['document_allocations'][0]['document_id'] = str_repeat('a', 64);
        $matrix[2]['document_allocations'][0]['amount'] = '120000.0001';
        foreach ($matrix as $input) {
            try { app(ReconciliationWorkflow::class)->createBank($this->maker, $input); $this->fail('Invalid document accepted'); }
            catch (DomainException $e) { $this->assertContains($e->getMessage(), ['BANK_DOCUMENT_SELECTION_INVALID', 'BANK_DOCUMENT_LINK_REQUIRED', 'BANK_DOCUMENT_CAPACITY_EXCEEDED']); }
        }
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
    }

    public function test_catalog_is_scoped_searchable_paginated_and_does_not_publish_finance(): void
    {
        config(['v2.bank_async_display' => false]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $scope = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'bank_transaction_id' => $this->tx[0]->id, 'cutoff' => '2026-11-02'];
        $catalog = '/bank/allocation-documents?'.http_build_query($scope);
        $url = $catalog.'&type=AR';
        $this->getJson($url)->assertOk()->assertJsonPath('total', 2)->assertJsonPath('bank_remaining', '200000.0000')->assertJsonPath('rows.0.type', 'AR');
        $invoice = $this->getJson($url.'&q=12011')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.document', 'AR-12011');
        $payment = $this->getJson($catalog.'&type=IP')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.type', 'IP');
        foreach ([[$invoice, ['11']], [$payment, ['10', '11']]] as [$response, $keys]) {
            $linkedKeys = [];
            foreach ($response->json('rows.0.invoice_links') as $link) {
                $this->assertSame('/workspace/ar', parse_url($link['url'], PHP_URL_PATH));
                parse_str(parse_url($link['url'], PHP_URL_QUERY), $query);
                $this->assertSame('Daftar Invoice', $query['tab']);
                $this->assertSame((string) $this->source->id, $query['source_id']);
                $linkedKeys[] = $query['document_key'];
            }
            $this->assertEqualsCanonicalizing($keys, $linkedKeys);
            $this->assertStringContainsString('gl_key=2%3A0', $response->json('rows.0.journal_url'));
        }
        $this->getJson($catalog.'&journal_document='.str_repeat('0', 64))
            ->assertOk()->assertJsonPath('invoice_links', [])->assertJsonPath('journal_url', null);
        $this->getJson($url.'&q=NOT_FOUND')->assertOk()->assertJsonPath('total', 0);
        $revision = $this->getJson($url)->json('source_revision');
        $search = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'bank_transaction_id' => $this->tx[0]->id, 'cutoff' => '2026-11-02', 'type' => 'AR', 'q' => '12011', '_source_revision' => $revision];
        $this->postJson('/bank/allocation-documents/search', $search)->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/bank/allocation-documents/search', array_replace($search, ['_source_revision' => 'STALE']))->assertStatus(409);
        $bankSearch = array_intersect_key($search, array_flip(['account_id', 'snapshot_id', 'cutoff', '_source_revision'])) + ['q' => 'REF02'];
        $this->postJson('/bank/allocation-mutations/search', $bankSearch)->assertOk()->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.id', $this->tx[1]->id)->assertJsonPath('rows.0.signed', '-300000.0000');
        $this->getJson($catalog.'&type=JE&manual=1&q=3%3A0')->assertOk()->assertJsonPath('rows.0.unavailable', null)
            ->assertJsonPath('rows.0.signed', '-300000.0000');
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->get('/workspace/bank?tab=Matching&snapshot_id='.$this->sap->id.'&cutoff=2026-11-02')->assertOk()
            ->assertSee('data-bank-document-allocation', false)
            ->assertSee('aria-label="Tutup pemilih dokumen">Tutup</button>', false)
            ->assertSee('aria-label="Tutup detail dokumen">Tutup</button>', false)
            ->assertDontSee('Contoh 123:0');
    }

    public function test_allocation_form_submits_the_active_source_revision_and_reads_snapshot_once(): void
    {
        config(['v2.bank_async_display' => false, 'v2.batch_actions' => true]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $page = $this->get('/workspace/bank?'.http_build_query([
            'tab' => 'Matching', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'bank_transaction_id' => $this->tx[0]->id, 'cutoff' => '2026-11-02',
        ]))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $form = $xpath->query('//form[@data-bank-document-allocation]')->item(0);
        $this->assertNotNull($form);
        $fields = [];
        foreach ($xpath->query('.//input[@type="hidden"]', $form) as $field) {
            $fields[$field->getAttribute('name')] = $field->getAttribute('value');
        }
        $this->assertNotEmpty($fields['_source_revision'] ?? null);
        $this->assertSame($form->getAttribute('data-source-revision'), $fields['_source_revision']);
        $fields['manual_allocations'] = array_map(fn ($row) => $row + ['bank_transaction_id' => $this->tx[0]->id], $this->input($this->children())['document_allocations']);
        $page->assertDontSee('name="manual_evidence', false);
        $this->post('/bank/cases', array_replace($fields, ['_source_revision' => 'STALE']))->assertStatus(409);
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());

        $this->partialMock(SnapshotEvidence::class, fn ($mock) => $mock->shouldReceive('readBank')->once()
            ->with($this->sap->id, $this->account->id, '2026-11-02')->passthru());
        $response = $this->post('/bank/cases', $fields)->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('control_error');
        $this->app->forgetInstance(SnapshotEvidence::class); // The one-read expectation covers this save, not later page requests.
        $this->assertStringNotContainsString('case_id=', $response->headers->get('Location'));
        $case = ReconciliationCase::where('company_id', $this->company->id)->sole();
        $this->assertSame('matched', $case->status);
        $this->assertSame('200000.0000', $case->payload['allocations'][0]['amount']);
        $this->assertCount(2, $case->payload['document_evidence']);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $match = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $this->assertSame('MATCHED', $match->matching_status);
        $this->assertSame('ALLOCATED', $match->workflow_status);
        $this->get($response->headers->get('Location'))->assertOk()->assertDontSee('id="bank-batch-approval"', false)
            ->assertSee('data-bank-allocation-breakdown', false)->assertSee('AR-12010')->assertSee('AR-12011')
            ->assertSee('JE 2:0')->assertSee('Rp 120.000')->assertSee('Rp 80.000')->assertDontSee('Menunggu review')
            ->assertDontSee('id="bank-review-approval"', false);
        $previousLink = $response->headers->get('Location').'&matching_status=MATCHED';
        $this->get($previousLink)->assertOk()->assertSee('data-bank-allocation-breakdown', false);
    }

    public function test_manual_allocation_can_be_reviewed_and_approved_through_independent_batches(): void
    {
        config(['v2.bank_async_display' => false, 'v2.batch_actions' => true]);
        $case = $this->manualDraft([[$this->tx[0]->id, $this->children()[0]['id'], '120000']], submit: true);
        $this->assertSame('submitted', $case->status);
        foreach (['review' => $this->reviewer, 'approve' => $this->approver] as $action => $actor) {
            $this->actingAs($actor)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
            $this->post('/bank/batches', [
                '_source_revision' => session(\App\Services\GlobalSourceContext::KEY)['revision'],
                'action' => $action, 'request_key' => (string) Str::uuid(),
                'items' => [['id' => $case->id, 'version' => $case->version]],
            ])->assertRedirect();
            $batch = ReconciliationBatch::where('actor_id', $actor->id)->where('action', $action)->sole();
            app(ReconciliationBatches::class)->execute($batch->id);
            $this->assertSame('succeeded', ReconciliationBatchItem::where('reconciliation_batch_id', $batch->id)->sole()->status);
            $case->refresh();
        }
        $this->assertSame('approved', $case->status);
        $this->assertSame('120000.0000', app(BankReconciliation::class)->bankConsumed($this->tx[0]->id));
    }

    public function test_manual_payment_and_invoice_evidence_do_not_duplicate_cash(): void
    {
        $this->objects['Invoices'][] = array_replace($this->objects['Invoices'][0], ['DocEntry' => 12, 'DocNum' => 12012]);
        $this->sap = $this->snapshot($this->objects);
        $rows = collect($this->rows());
        $payment = $rows->firstWhere('type', 'IP');
        $invoice = $rows->firstWhere('type', 'AR');
        $unlinked = $rows->firstWhere('document', 'AR-12012');
        $case = $this->manualDraft([
            [$this->tx[0]->id, $payment['id'], '150000'],
            [$this->tx[0]->id, $invoice['id'], '0'],
            [$this->tx[0]->id, $unlinked['id'], '0'],
        ]);
        $id = $this->tx[0]->id;
        $this->assertSame('50000.0000', $case->payload['signed_remaining'][$id]);
        $this->assertCount(1, $case->payload['allocations']);
        $this->assertCount(3, $case->payload['document_evidence']);
        $this->assertSame('PARTIAL_MATCH', BankMatchCurrent::findOrFail($id)->matching_status);
        $snapshot = $this->approvedCase($case);
        $this->assertSame('partial', $snapshot->payload['result']);
        $this->assertSame('PARTIAL_MATCH', BankMatchCurrent::findOrFail($id)->matching_status);
        $this->assertSame('150000.0000', app(BankReconciliation::class)->bankConsumed($id));
    }

    public function test_manual_save_waits_for_verified_snapshot_and_reuses_the_sealed_source(): void
    {
        config(['v2.bank_async_display' => true, 'queue.default' => 'database', 'v2.batch_actions' => true]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $context = session(\App\Services\GlobalSourceContext::KEY);
        $row = $this->children()[0];
        $input = [
            '_source_revision' => $context['revision'],
            'kind' => 'matching', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
            'manual_allocations' => [['bank_transaction_id' => $this->tx[0]->id, 'document_id' => $row['id'], 'amount' => '120000']],
        ];
        $cases = ReconciliationCase::where('company_id', $this->company->id);
        $this->postJson('/bank/cases', $input)->assertStatus(202)->assertJsonPath('pending', true);
        Queue::assertPushed(\App\Jobs\WarmBankWorkspaceProjection::class, fn ($job) => $job->projectionKind === 'allocation');
        $this->assertSame(0, $cases->count());

        app(BankIssueSnapshot::class)->read($this->account, $this->sap, '2026-11-02');
        $this->partialMock(SnapshotEvidence::class, fn ($mock) => $mock->shouldNotReceive('readBank'));
        $response = $this->postJson('/bank/cases', $input)->assertOk()->assertJsonStructure(['redirect']);
        $this->assertStringNotContainsString('case_id=', $response->json('redirect'));
        $this->assertSame('matched', $cases->sole()->status);

        $unexpected = (array) DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $this->sap->id)->first();
        unset($unexpected['id']);
        $unexpected['source_key'] = 'REGRESSION_ONLY_ADDITIONAL_ROW';
        try {
            DB::table('sap_snapshot_rows')->insert($unexpected);
            $this->fail('A sealed publication accepted another source row.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
            $this->assertStringContainsString('SAP_PUBLICATION_MEMBERSHIP_SEALED', $e->errorInfo[2]);
        }
        $this->postJson('/bank/cases', $input)->assertOk();
        $this->assertSame(1, $cases->count());
    }

    public function test_manual_opposite_signs_post_net_and_keep_the_remaining_debit(): void
    {
        $rows = collect($this->rows());
        $credit = $rows->firstWhere('gl_key', '2:0');
        $debit = $rows->firstWhere('gl_key', '3:0');
        $id = $this->tx[1]->id;
        $case = $this->manualDraft([[$id, $debit['id'], '300000'], [$id, $credit['id'], '200000']]);
        $this->assertSame('-200000.0000', $case->payload['signed_remaining'][$id]);
        $view = app(\App\Services\Reconciliation\BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $this->assertSame(1, $view['paired_bank_count']);
        $this->assertSame([$this->tx[0]->id, $id, $id], array_column($view['pairs']['rows'], 'id'));
        $links = array_column(array_slice($view['pairs']['rows'], 1), 'link');
        $this->assertSame(['allocated', 'allocated'], array_column($links, 'status'));
        $this->assertSame([$id, $id], array_column($links, 'bank_id'));
        $this->assertSame(['200000.0000', '300000.0000'], array_column($links, 'amount'));
        $this->assertSame('300000.0000', $view['bank_allocation']['remaining_out']);
        $snapshot = $this->approvedCase($case);
        $engine = app(BankReconciliation::class);
        $this->assertSame('100000.0000', $engine->bankConsumed($id));
        $this->assertSame(['2:0' => '200000.0000', '3:0' => '300000.0000'], $engine->glConsumedBatch($this->source->id, $snapshot->payload['gl_evidence']));
        $this->assertSame('PARTIAL_MATCH', BankMatchCurrent::findOrFail($id)->matching_status);
    }

    public function test_manual_out_of_capacity_comparison_can_be_approved_as_evidence_without_gl_consumption(): void
    {
        $rows = collect($this->rows());
        $bank = $this->tx[1]->id;
        $otherDirection = $rows->firstWhere('gl_key', '2:0');
        $case = $this->manualDraft([[$bank, $otherDirection['id'], '200000']]);
        $this->assertSame('bank_manual_difference', $case->payload['result']);
        $this->assertSame('-500000.0000', $case->payload['signed_remaining'][$bank]);
        $snapshot = $this->approvedCase($case);
        $this->assertSame('DISCREPANCY', BankMatchCurrent::findOrFail($bank)->matching_status);
        $this->assertSame(0, BankAllocation::where('reconciliation_snapshot_id', $snapshot->id)->count());
        $this->assertSame('0.0000', app(BankReconciliation::class)->bankConsumed($bank));

        $debit = $rows->firstWhere('gl_key', '3:0');
        $replacement = $this->manualDraft([[$bank, $debit['id'], '300000']]);
        $this->approvedCase($replacement);
        $this->assertSame('MATCHED', BankMatchCurrent::findOrFail($bank)->matching_status);
    }

    private function manualDraft(array $rows, bool $submit = false): ReconciliationCase
    {
        return app(ReconciliationWorkflow::class)->createBank($this->maker, [
            'kind' => 'matching', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
            'manual_allocations' => array_map(fn ($row) => ['bank_transaction_id' => $row[0], 'document_id' => $row[1], 'amount' => $row[2]], $rows),
            'manual_evidence' => ['note' => 'Skenario pengujian menggunakan bukti mutasi dan jurnal sintetis.'],
        ], submitManual: $submit);
    }

    public function test_wrong_bank_transaction_and_revoked_document_permission_are_rejected(): void
    {
        $role = \App\Models\Role::where('code', 'accounting_staff')->firstOrFail();
        $ids = \Illuminate\Support\Facades\DB::table('permissions')->where('code', 'ar.view')->pluck('id');
        \Illuminate\Support\Facades\DB::table('role_permissions')->whereIn('permission_id', $ids)->whereIn('role_id', $this->maker->roles()->pluck('roles.id'))->delete();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(ReconciliationWorkflow::class)->createBank($this->maker, $this->input($this->children()));
    }

    public function test_partial_invoice_attribution_cannot_be_used_twice_after_approval(): void
    {
        $child = $this->children()[0]; $w = app(ReconciliationWorkflow::class);
        $c = $w->createBank($this->maker, $this->input([$child]));$this->approvedCase($c);
        $input = $this->input([$child]);$input['document_allocations'][0]['amount'] = '1';
        $this->expectExceptionMessage('BANK_DOCUMENT_CAPACITY_EXCEEDED');
        $w->createBank($this->maker, $input);
    }
}
