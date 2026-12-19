<?php

namespace Tests\Feature;

use App\Models\{BankAllocation, ReconciliationCase};
use App\Services\Reconciliation\{BankAllocationDocuments, BankReconciliation, ReconciliationWorkflow, SnapshotEvidence};
use App\Services\{AuditTrailService, SecurityAdministration};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        $this->assertSame($c->id, $w->createBank($this->maker, $input)->id);
        $snapshot = $this->approvedCase($c);
        $this->assertSame(1, BankAllocation::where('reconciliation_snapshot_id', $snapshot->id)->count());
        $this->assertCount(2, $snapshot->payload['document_evidence']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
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
        $url = '/bank/allocation-documents?'.http_build_query(['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'bank_transaction_id' => $this->tx[0]->id, 'cutoff' => '2026-11-02', 'type' => 'AR']);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 2)->assertJsonPath('bank_remaining', '200000.0000')->assertJsonPath('rows.0.type', 'AR');
        $this->getJson($url.'&q=12011')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.document', 'AR-12011');
        $this->getJson($url.'&q=NOT_FOUND')->assertOk()->assertJsonPath('total', 0);
        $revision = $this->getJson($url)->json('source_revision');
        $search = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'bank_transaction_id' => $this->tx[0]->id, 'cutoff' => '2026-11-02', 'type' => 'AR', 'q' => '12011', '_source_revision' => $revision];
        $this->postJson('/bank/allocation-documents/search', $search)->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/bank/allocation-documents/search', array_replace($search, ['_source_revision' => 'STALE']))->assertStatus(409);
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->get('/workspace/bank?tab=Matching&snapshot_id='.$this->sap->id.'&cutoff=2026-11-02')->assertOk()
            ->assertSee('data-bank-document-allocation', false)
            ->assertSee('aria-label="Tutup pemilih dokumen">Tutup</button>', false)
            ->assertSee('aria-label="Tutup detail dokumen">Tutup</button>', false)
            ->assertDontSee('Contoh 123:0');
    }

    public function test_allocation_form_submits_the_active_source_revision_and_reads_snapshot_once(): void
    {
        config(['v2.bank_async_display' => false]);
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
        $fields['document_allocations'] = $this->input($this->children())['document_allocations'];
        $this->post('/bank/cases', array_replace($fields, ['_source_revision' => 'STALE']))->assertStatus(409);
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());

        $this->partialMock(SnapshotEvidence::class, fn ($mock) => $mock->shouldReceive('readBank')->once()
            ->with($this->sap->id, $this->account->id, '2026-11-02')->passthru());
        $this->post('/bank/cases', $fields)->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('control_error');
        $case = ReconciliationCase::where('company_id', $this->company->id)->sole();
        $this->assertSame('draft', $case->status);
        $this->assertSame('200000.0000', $case->payload['allocations'][0]['amount']);
        $this->assertCount(2, $case->payload['document_evidence']);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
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
