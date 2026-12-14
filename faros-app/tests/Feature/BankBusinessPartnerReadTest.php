<?php

namespace Tests\Feature;

use App\Services\Reconciliation\{BankBusinessPartnerEvidence, BankCandidateGraph, BankWorkspaceProjection, SnapshotEvidence};
use App\Services\SecurityAdministration;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankBusinessPartnerReadTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp(); $this->financeFixture();
        $this->objects['IncomingPayments'][0] += ['CardName'=>'TEST RECEIPT', 'DocType'=>'rCustomer', 'TransferAccount'=>'BANK_GL', 'TransferSum'=>'200000'];
        $this->objects['JournalEntries'][1] += ['OriginalJournal'=>'ttReceipt', 'Original'=>20, 'UseAutoStorno'=>'tNO', 'StornoDate'=>null];
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
    }

    public function test_candidate_reads_native_customer_name_without_awarding_unproved_bank_partner_score(): void
    {
        $e = app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
        $graph = app(BankCandidateGraph::class); $index = $graph->index($e, $this->account, '2026-11-02');
        $this->assertSame('TEST_CUSTOMER', $index['2:0']['business_partner']);
        $this->assertSame('TEST RECEIPT', $index['2:0']['business_partner_name']);
        $this->assertSame('customer', $index['2:0']['business_partner_type']);
        $p = $graph->evaluate($this->tx[0], $index['2:0'], '200000.0000', '200000.0000', '2026-11-02', true);
        $this->assertSame(0, $p['confidence']['components']['business_partner']);
        $this->assertFalse($p['business_partner_evidence']['bank_identity_verified']);
    }

    public function test_gl_payment_is_labeled_account_without_changing_cash_leg_relationship(): void
    {
        $this->objects['IncomingPayments'][0]['DocType'] = 'rAccount';
        $this->objects['IncomingPayments'][0]['CardCode'] = 'NON_BP_GL';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $e = app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
        $p = app(BankCandidateGraph::class)->index($e, $this->account, '2026-11-02')['2:0'];
        $this->assertNull($p['business_partner']);
        $this->assertSame('account', $p['business_partner_type']);
        $this->assertTrue($p['relationship_proven']);
    }

    public function test_partner_companion_projection_is_encrypted_scoped_and_contains_no_cash_catalog(): void
    {
        $reader = app(BankWorkspaceProjection::class);
        $full = $reader->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02');
        $partner = $reader->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', partnerOnly: true);
        $this->assertSame($full['partners'], $partner['partners']);
        $this->assertSame('customer', $partner['partners']['2:0']['type']);
        $this->assertSame([], $partner['lines']);
        $this->assertSame([], $partner['payments']);
        $this->assertSame([], $partner['documents']);
    }

    public function test_cached_partner_projection_does_not_grant_revoked_company_access(): void
    {
        $reader = app(BankWorkspaceProjection::class);
        $reader->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', partnerOnly: true);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->expectException(AuthorizationException::class);
        $reader->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', partnerOnly: true);
    }

    public function test_document_companion_keeps_searchable_names_without_duplicating_payment_payload(): void
    {
        $reader = app(BankWorkspaceProjection::class);
        $full = $reader->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02');
        $documents = $reader->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', deferBuild: true, documentsOnly: true);
        $this->assertSame($full['documents'], $documents['documents']);
        $this->assertSame($full['lines'], $documents['lines']);
        $this->assertSame([], $documents['payments']);
        $this->assertSame([], $documents['partners']);
        $this->assertContains('TEST RECEIPT', array_column($documents['documents'], 'partner_name'));
    }

    public function test_document_catalog_search_finds_native_partner_name_through_request_body(): void
    {
        config(['v2.bank_async_display'=>false]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice'=>'sap:'.$this->source->id]);
        $input = ['account_id'=>$this->account->id, 'snapshot_id'=>$this->sap->id, 'bank_transaction_id'=>$this->tx[0]->id, 'cutoff'=>'2026-11-02', 'q'=>'TEST RECEIPT'];
        $revision = $this->getJson('/bank/allocation-documents?'.http_build_query(array_diff_key($input, ['q'=>true])))->assertOk()->json('source_revision');
        $this->postJson('/bank/allocation-documents/search', $input + ['_source_revision'=>$revision])
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.partner_name', 'TEST RECEIPT')->assertJsonPath('rows.0.partner_type', 'customer');
        $this->postJson('/bank/allocation-documents/search', $input + ['_source_revision'=>'STALE'])->assertStatus(409);
    }

    public function test_partner_names_are_html_escaped_and_never_certify_bank_identity(): void
    {
        $bp = ['code'=>'QA_CODE', 'name'=>'<script>alert(1)</script>', 'type'=>'vendor', 'status'=>'document_evidenced', 'reason'=>'SAP_DOCUMENT_CARD_IDENTITY'];
        $html = Blade::render("@include('workspace.pages.bank-business-partner',['bp'=>\$bp,'legacyCode'=>null])", compact('bp'));
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('mutasi bank diperiksa terpisah', $html);
    }
}
