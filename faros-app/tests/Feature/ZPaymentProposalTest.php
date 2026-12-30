<?php

namespace Tests\Feature;

use App\Models\PaymentApiReceipt;
use App\Models\ZPaymentProposal;
use App\Services\Reconciliation\PaymentApiHistory;
use App\Services\Reconciliation\PaymentFindings;
use App\Services\Reconciliation\PaymentSubmissionScope;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ZPaymentProposalTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('z_payment_proposals')) {
            $this->markTestSkipped('Run the FAROS QA proposal migration before this test.');
        }

        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'sap.cumulative_period_enabled' => false,
            'z_payments.enabled' => true, 'z_payments.company_dbs' => ['Z_FAROS_DUMMY'],
            'z_payments.api_urls' => ['ip' => '', 'op' => '', 'cash_flow' => ''], 'z_payments.incoming_type' => '2']);
    }

    private function prepareEvidence(string $companyDb = 'Z_FAROS_DUMMY', bool $existingPayments = false): void
    {
        $this->financeFixture(statementFixture: 'statement-matching-groups.csv', companyDb: $companyDb);
        $this->objects['ChartOfAccounts'][0]['FormatCode'] = '1.1.1.14.21.07';
        $this->objects['IncomingPayments'] = [];
        $this->objects['VendorPayments'] = [];
        foreach ([1 => 2, 2 => 3] as $position => $id) {
            $this->objects['JournalEntries'][$position] += ['OriginalJournal' => 'ttJournalEntry', 'Original' => $id,
                'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        }
        $this->objects['Invoices'] = [$this->invoice(10, 2, 'TEST_CUSTOMER', '200000')];
        $this->objects['PurchaseInvoices'] = [$this->invoice(20, 3, 'TEST_VENDOR', '300000')];
        if ($existingPayments) {
            $this->objects['JournalEntries'][1]['OriginalJournal'] = 'ttReceipt';
            $this->objects['JournalEntries'][1]['Original'] = 31;
            $this->objects['JournalEntries'][2]['OriginalJournal'] = 'ttVendorPayment';
            $this->objects['JournalEntries'][2]['Original'] = 32;
            $this->objects['IncomingPayments'] = [['DocEntry' => 31, 'DocDate' => '2026-11-01', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO']];
            $this->objects['VendorPayments'] = [['DocEntry' => 32, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_VENDOR', 'Cancelled' => 'tNO']];
        }
        $this->sap = $this->snapshot();
        [$arA, $arB, $ap] = collect($this->tx)->keyBy('reference')->only(['REF100', 'REF101', 'BILL'])->pipe(fn ($rows) => [$rows['REF100'], $rows['REF101'], $rows['BILL']]);
        app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([
            ['bank_transaction_id' => $arA->id, 'gl_key' => '2:0', 'amount' => '80000'],
            ['bank_transaction_id' => $arB->id, 'gl_key' => '2:0', 'amount' => '120000'],
            ['bank_transaction_id' => $ap->id, 'gl_key' => '3:0', 'amount' => '300000'],
        ]), completeMatching: true);
        $this->denyNetwork();
    }

    public function test_two_mutations_produce_one_ar_proposal_and_ap_is_also_discovered(): void
    {
        $this->prepareEvidence();
        $filters = $this->filters();
        $this->actingAs($this->maker)->get(route('bank.z-payments.index', $filters))->assertOk()
            ->assertSee('IP · Invoice 1010')->assertSee('OP · Invoice 1020')->assertSee('2 mutasi')
            ->assertSee('Outstanding Rp 200.000')->assertSee('Total alokasi Rp 200.000')->assertSee('Selisih Rp 0');
        $draft = $filters + ['invoice' => 'ar:10'];
        $this->post(route('bank.z-payments.store'), $draft)->assertRedirect()->assertSessionMissing('control_error');
        $this->post(route('bank.z-payments.store'), $draft)->assertRedirect()->assertSessionMissing('control_error');
        $proposal = ZPaymentProposal::sole();
        $ip = route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]);
        $op = route('bank.z-payments.submit.op', ['proposal' => $proposal->id]);
        $this->assertSame('draft', $proposal->status);
        $this->assertSame('200000.0000', $proposal->payload['outstanding']);
        $this->assertCount(2, $proposal->payload['allocations']);
        $this->assertSame(3, DB::table('z_payment_claims')->count());
        $this->actingAs($this->approver)->postJson($this->submission($proposal), $filters)
            ->assertConflict()->assertJsonPath('code', 'PAYMENT_APPROVAL_REQUIRED');
        $this->postJson($ip, $filters)->assertConflict()->assertJsonPath('code', 'PAYMENT_APPROVAL_REQUIRED');
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $filters + ['version' => 1])
            ->assertRedirect()->assertSessionHas('control_error');
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $filters + ['version' => 1])
            ->assertRedirect()->assertSessionMissing('control_error');
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $filters + ['version' => 2])
            ->assertRedirect()->assertSessionMissing('control_error');
        $this->assertSame('approved', $proposal->fresh()->status);
        $this->assertEquals($this->reviewer->id, $proposal->fresh()->reviewer_id);
        $this->assertEquals($this->approver->id, $proposal->fresh()->approver_id);
        $this->assertSame(3, DB::table('audit_events')->where('action', 'payment.z_proposal_changed')->count());
        $this->assertSame(0, DB::table('faros_payment_intents')->count());
        $this->assertSame(0, DB::table('faros_payment_attempts')->count());
        $this->postJson($this->submission($proposal), $filters)
            ->assertStatus(503)->assertJsonPath('code', 'PAYMENT_API_UNCONFIGURED');
        $this->postJson($op, $filters + ['paymentType' => 'ip'])
            ->assertConflict()->assertJsonPath('code', 'PAYMENT_TYPE_MISMATCH');
        config(['z_payments.api_urls.ip' => 'https://payments.example.invalid/incoming']);
        $this->postJson($ip, $filters + ['User' => '009999'])
            ->assertConflict()->assertJsonPath('code', 'PAYMENT_SENDER_NIK_REQUIRED');
        $this->approver->forceFill(['nik' => '0060528'])->save();
        $this->postJson($ip, $filters)->assertStatus(503)->assertJsonPath('code', 'PAYMENT_CASH_FLOW_UNCONFIGURED')
            ->assertDontSee('payments.example.invalid');
        $this->travelTo(CarbonImmutable::parse('2026-12-29 18:30:00', 'UTC'));
        $preview = route('bank.z-payments.payload-draft', ['proposal' => $proposal->id, 'account_id' => $this->account->id]);
        $response = $this->getJson($preview.'&User=009999')->assertOk()->assertJsonPath('status', 'DRAFT')->assertJsonPath('payload.0.DB', 'Z_FAROS_DUMMY')
            ->assertJsonPath('payload.0.DocDate', '2026-12-30')->assertJsonPath('payload.0.DocDueDate', '2026-12-30')
            ->assertJsonPath('payload.0.TaxDate', '2026-12-30')->assertJsonPath('payload.0.TransferDate', '2026-12-30')
            ->assertJsonPath('payload.0.Project', '')->assertJsonPath('payload.0.Remarks', 'Catatan invoice AR 1010')
            ->assertJsonPath('payload.0.User', '0060528')
            ->assertJsonPath('payload.0.Invoice.0.NoAR', '1010')->assertJsonPath('payload.0.TotalBayar', '200000.0000')
            ->assertJsonPath('payload.0.Invoice.0.WTax', 0)->assertJsonPath('payload.0.Invoice.0.Disc', 0)
            ->assertJsonPath('payload.0.FeeTransfer', 0)->assertJsonPath('payload.0.NoIP', 'IP.FAROS.'.strtoupper(str_replace('-', '', $proposal->id)));
        $this->assertNotContains('User', $response->json('pending'));
        $this->actingAs($this->maker)->getJson($preview)->assertForbidden();
        $this->actingAs($this->approver);
        $page = $this->get(route('bank.z-payments.index', $filters))->assertOk()->assertSee('Disetujui di FAROS');
        if ($directory = getenv('FAROS_Z_PAYMENT_VISUAL_DIR')) {
            file_put_contents($directory.'/proposals.html', preg_replace(
                '/(name="_token" value="|name="csrf-token" content=")[^"]*/', '$1', $page->getContent()));
        }
        Http::assertNothingSent();
    }

    public function test_op_preview_uses_ap_remarks_without_inventing_the_outgoing_api_schema(): void
    {
        $this->prepareEvidence();
        $filters = $this->filters();
        $this->actingAs($this->maker)->post(route('bank.z-payments.store'), $filters + ['invoice' => 'ap:20'])->assertRedirect();
        $proposal = ZPaymentProposal::sole();
        $preview = route('bank.z-payments.payload-draft', ['proposal' => $proposal->id, 'account_id' => $this->account->id]);
        $this->actingAs($this->approver)->getJson($preview)->assertNotFound();
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $filters + ['version' => 1])->assertRedirect();
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $filters + ['version' => 2])->assertRedirect();
        $op = route('bank.z-payments.submit.op', ['proposal' => $proposal->id]);
        config(['z_payments.api_urls.ip' => 'https://payments.example.invalid/incoming']);
        $this->postJson($op, $filters)->assertStatus(503)->assertJsonPath('code', 'PAYMENT_API_UNCONFIGURED');
        $this->postJson(route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]), $filters)
            ->assertConflict()->assertJsonPath('code', 'PAYMENT_TYPE_MISMATCH');
        config(['z_payments.api_urls.op' => 'https://payments.example.invalid/outgoing']);
        $this->approver->forceFill(['nik' => '000123'])->save();
        $sender = $this->actor('finance_accounting_manager');
        app(SecurityAdministration::class)->grantCompany($this->admin, $sender->id, $this->company->id, true, true);
        $this->actingAs($sender)->getJson($preview)->assertOk()->assertJsonPath('common_fields.User', null)
            ->assertJsonPath('pending.1', 'User');
        $this->postJson($op, $filters + ['User' => '000123'])
            ->assertConflict()->assertJsonPath('code', 'PAYMENT_SENDER_NIK_REQUIRED');
        $sender->forceFill(['nik' => '000456'])->save();
        $this->postJson($op, $filters)->assertStatus(503)->assertJsonPath('code', 'PAYMENT_API_ADAPTER_UNAVAILABLE')
            ->assertDontSee('payments.example.invalid');
        $this->travelTo(CarbonImmutable::parse('2026-12-30 08:00:00', 'Asia/Jakarta'));
        $this->getJson($preview)->assertOk()->assertJsonPath('payment_type', 'OP')
            ->assertJsonPath('common_fields.DocDate', '2026-12-30')->assertJsonPath('common_fields.Project', '')
            ->assertJsonPath('common_fields.User', '000456')
            ->assertJsonPath('common_fields.Remarks', 'Catatan invoice AP 1020')->assertJsonPath('common_fields.FeeTransfer', 0)
            ->assertJsonPath('invoice.WTax', 0)->assertJsonPath('invoice.Disc', 0)->assertJsonPath('pending.0', 'OP_CONTRACT')
            ->assertJsonMissingPath('payload');
        Http::assertNothingSent();
    }

    public function test_real_outstanding_change_blocks_approval_without_sending(): void
    {
        $this->prepareEvidence();
        $filters = $this->filters();
        $this->actingAs($this->maker)->post(route('bank.z-payments.store'), $filters + ['invoice' => 'ap:20'])
            ->assertRedirect()->assertSessionMissing('control_error');
        $proposal = ZPaymentProposal::sole();
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $filters + ['version' => 1])
            ->assertRedirect()->assertSessionMissing('control_error');
        $this->objects['PurchaseInvoices'][0]['PaidToDate'] = '25000';
        $this->sap = $this->snapshot();
        $this->denyNetwork();
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $filters + ['version' => 2])
            ->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame('reviewed', $proposal->fresh()->status);
        $this->assertNull($proposal->fresh()->approver_id);
        Http::assertNothingSent();
    }

    public function test_incoming_payment_uses_the_scoped_cash_flow_and_records_one_confirmed_request(): void
    {
        $proposal = $this->approvedIncoming();
        $flows = 'https://payments.example.invalid/cash-flows';
        $payments = 'https://payments.example.invalid/incoming';
        Http::fake([
            $flows => Http::response(['returncode' => 200, 'companydb' => 'Z_FAROS_DUMMY', 'data' => [
                ['CFWId' => '46', 'CFWName' => 'Pelunasan AR Invoice'],
                ['CFWId' => '47', 'CFWName' => 'Titip bayar'],
            ]]),
            $payments => fn ($request) => Http::response(['returncode' => 200, 'companydb' => 'Z_FAROS_DUMMY',
                'docentry' => 200483873, 'docnum' => 261000011, 'json_sap' => $request->data()]),
        ]);
        $cashFlowPage = route('bank.z-payments.cash-flows', ['proposal' => $proposal->id, 'account_id' => $this->account->id]);
        $this->actingAs($this->maker)->getJson($cashFlowPage)->assertForbidden();
        Http::assertNothingSent();
        $page = $this->actingAs($this->approver)->get($cashFlowPage)->assertOk()->assertSee('Pelunasan AR Invoice')->assertSee('Kirim IP ke Z_FAROS_DUMMY');
        if ($directory = getenv('FAROS_Z_PAYMENT_VISUAL_DIR')) {
            file_put_contents($directory.'/incoming-cash-flow.html', preg_replace(
                '/(name="_token" value="|name="csrf-token" content=")[^"]*/', '$1', $page->getContent()));
        }
        $this->getJson($cashFlowPage)->assertOk()->assertJsonPath('data.0.CFWId', '46');
        $submit = route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]);
        $this->postJson($submit, ['account_id' => $this->account->id, 'cash_flow_id' => 78])
            ->assertUnprocessable()->assertJsonPath('code', 'PAYMENT_SUBMISSION_BLOCKED');
        Http::assertNotSent(fn ($request) => $request->url() === $payments);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 08:00:00', 'Asia/Jakarta'));
        $data = ['account_id' => $this->account->id, 'cash_flow_id' => 46, 'User' => 'falsified-nik', 'DB' => 'OTHER_DB'];
        $response = $this->postJson($submit, $data);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $response->assertJsonPath('docentry', '200483873')->assertJsonPath('docnum', '261000011');
        $this->postJson($submit, $data)->assertOk()->assertJsonPath('request_id', $response->json('request_id'));
        Http::assertSent(fn ($request) => $request->url() === $flows && $request->method() === 'POST'
            && $request->data() === [['DB' => 'Z_FAROS_DUMMY']]);
        Http::assertSent(fn ($request) => $request->url() === $payments && $request->method() === 'POST'
            && $request[0]['DB'] === 'Z_FAROS_DUMMY' && $request[0]['User'] === '0060528' && $request[0]['CashFlowID'] === 46
            && $request[0]['TipeIncoming'] === '2' && $request[0]['DocDate'] === '2026-12-30'
            && $request[0]['TransferAccount'] === '1.1.1.14.21.07' && $request[0]['Invoice'][0]['NoAR'] === '1010'
            && str_contains($request->body(), '"TotalBayar":200000.0000')
            && $request[0]['NoIP'] === 'IP.FAROS.'.strtoupper(str_replace('-', '', $proposal->id)));
        $this->assertCount(1, Http::recorded(fn ($request) => $request->url() === $payments));
        $this->assertDatabaseHas('payment_api_receipts', ['proposal_id' => $proposal->id, 'sap_doc_number' => '261000011']);
    }

    public function test_incoming_payment_blocks_a_cash_flow_response_from_another_company_and_never_retries_an_unknown_post(): void
    {
        $proposal = $this->approvedIncoming();
        $flows = 'https://payments.example.invalid/cash-flows';
        $payments = 'https://payments.example.invalid/incoming';
        $items = [['CFWId' => '46', 'CFWName' => 'Pelunasan AR Invoice']];
        Http::fake([
            $flows => Http::sequence()
                ->push(['returncode' => 200, 'companydb' => 'Z_OTHER', 'data' => $items])
                ->push(['returncode' => 200, 'companydb' => 'Z_FAROS_DUMMY', 'data' => $items]),
            $payments => Http::failedConnection(),
        ]);
        $submit = route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]);
        $input = ['account_id' => $this->account->id, 'cash_flow_id' => 46];
        $this->postJson($submit, $input)->assertUnprocessable()->assertJsonPath('code', 'PAYMENT_SUBMISSION_BLOCKED');
        Http::assertNotSent(fn ($request) => $request->url() === $payments);
        $response = $this->postJson($submit, $input);
        $this->assertSame(409, $response->getStatusCode(), $response->getContent());
        $response->assertJsonPath('code', 'PAYMENT_SUBMISSION_UNCONFIRMED');
        $this->postJson($submit, $input)->assertConflict()->assertJsonPath('code', 'PAYMENT_SUBMISSION_UNCONFIRMED');
        $this->assertSame(1, DB::table('audit_events')->where('action', 'payment.api_submission_started')->where('entity_id', $proposal->id)->count());
        $this->assertDatabaseMissing('payment_api_receipts', ['proposal_id' => $proposal->id]);
    }

    public function test_incoming_payment_requires_confirmation_for_the_sent_cash_flow(): void
    {
        $proposal = $this->approvedIncoming();
        Http::fake([
            'https://payments.example.invalid/cash-flows' => Http::response(['returncode' => 200, 'companydb' => 'Z_FAROS_DUMMY',
                'data' => [['CFWId' => '46', 'CFWName' => 'Pelunasan AR Invoice']]]),
            'https://payments.example.invalid/incoming' => function ($request) {
                $echo = $request->data();
                $echo[0]['CashFlowID'] = 47;

                return Http::response(['returncode' => 200, 'companydb' => 'Z_FAROS_DUMMY',
                    'docentry' => 200483873, 'docnum' => 261000011, 'json_sap' => $echo]);
            },
        ]);
        $submit = route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]);
        $this->postJson($submit, ['account_id' => $this->account->id, 'cash_flow_id' => 46])
            ->assertConflict()->assertJsonPath('code', 'PAYMENT_SUBMISSION_UNCONFIRMED');
        $this->assertDatabaseMissing('payment_api_receipts', ['proposal_id' => $proposal->id]);
    }

    private function approvedIncoming(): ZPaymentProposal
    {
        if (! Schema::hasTable('payment_api_receipts')) {
            $this->markTestSkipped('Run the FAROS QA receipt migration before this test.');
        }
        $this->prepareEvidence();
        $filters = $this->filters();
        $this->actingAs($this->maker)->post(route('bank.z-payments.store'), $filters + ['invoice' => 'ar:10'])->assertRedirect()->assertSessionMissing('control_error');
        $proposal = ZPaymentProposal::sole();
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $filters + ['version' => 1])->assertRedirect()->assertSessionMissing('control_error');
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $filters + ['version' => 2])->assertRedirect()->assertSessionMissing('control_error');
        $this->approver->forceFill(['nik' => '0060528'])->save();
        config(['z_payments.api_urls.ip' => 'https://payments.example.invalid/incoming',
            'z_payments.api_urls.cash_flow' => 'https://payments.example.invalid/cash-flows']);

        return $proposal->fresh();
    }

    public function test_workspace_reads_and_approves_non_dummy_evidence_locally_but_blocks_its_api_submission(): void
    {
        $this->prepareEvidence('FAROS_OPERATING_COMPANY_QA');
        $tab = ['module' => 'ar-ap-bank', 'tab' => 'IP/OP Otomatis'];
        $dates = ['period_start' => '2026-11-01', 'period_end' => '2026-11-02'];
        $url = route('workspace.show', $tab + $this->filters());
        $this->actingAs($this->maker);
        config(['z_payments.enabled' => false]);
        $this->get(route('workspace.show', ['module' => 'ar-ap-bank'] + $dates))
            ->assertOk()->assertSee('IP/OP Otomatis')->assertSee('data-invoice-bank-deferred', false);
        $findings = $this->get(route('workspace.show', $tab + $dates))->assertOk()
            ->assertSee('IP · Invoice 1010')->assertSee('OP · Invoice 1020')->assertSee('Buat usulan')
            ->assertDontSee('menunggu aktivasi');
        $this->get(route('bank.z-payments.index', $this->filters()))->assertOk()->assertSee('Buat usulan');
        $this->get(route('workspace.show', $tab + ['account_id' => $this->account->id + 10000] + $dates))->assertNotFound();
        $this->get($url)->assertOk()->assertSee('IP · Invoice 1010')->assertSee('OP · Invoice 1020')->assertSee('Buat usulan');
        $this->post(route('context.period'), $tab + ['account_id' => $this->account->id, 'action' => 'apply',
            'period_mode' => 'range', 'from' => $dates['period_start'], 'to' => $dates['period_end']])
            ->assertRedirect($url);
        $this->post(route('bank.z-payments.store'), $this->filters() + ['invoice' => 'ar:10', 'return_to_workspace' => 1])
            ->assertRedirect($url)->assertSessionMissing('control_error');
        $proposal = ZPaymentProposal::sole();
        $this->assertSame('draft', $proposal->status);
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $this->filters() + ['version' => 1])
            ->assertRedirect()->assertSessionMissing('control_error');
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $this->filters() + ['version' => 2])
            ->assertRedirect()->assertSessionMissing('control_error');
        $approved = $this->get($url)->assertOk()->assertSee('Disetujui di FAROS')->assertSee('Pengiriman API dibatasi');
        config(['z_payments.enabled' => true, 'z_payments.company_dbs' => ['Z_FAROS_DUMMY', 'FAROS_OPERATING_COMPANY_QA']]);
        $this->postJson($this->submission($proposal), $this->filters() + ['company_db' => 'Z_FAROS_DUMMY'])
            ->assertForbidden()->assertJsonPath('code', 'PAYMENT_API_SOURCE_BLOCKED');
        $this->postJson(route('bank.z-payments.submit.ip', ['proposal' => $proposal->id]), $this->filters())
            ->assertForbidden()->assertJsonPath('code', 'PAYMENT_API_SOURCE_BLOCKED');
        if ($directory = getenv('FAROS_Z_PAYMENT_VISUAL_DIR')) {
            foreach (['workspace-findings' => $findings, 'workspace-approved' => $approved] as $name => $page) {
                file_put_contents($directory.'/'.$name.'.html', preg_replace(
                    '/(name="_token" value="|name="csrf-token" content=")[^"]*/', '$1', $page->getContent()));
            }
        }
        Http::assertNothingSent();
    }

    public function test_workspace_shows_saved_findings_before_proposal_tables_are_available(): void
    {
        $this->prepareEvidence('FAROS_OPERATING_COMPANY_QA');
        $schema = Mockery::mock(Schema::getFacadeRoot());
        $schema->shouldReceive('hasTable')->with('z_payment_proposals')->andReturn(false)->once();
        $schema->shouldReceive('hasTable')->with('payment_api_receipts')->andReturn(false)->once();
        Schema::swap($schema);

        $this->actingAs($this->maker)->get(route('workspace.show', ['module' => 'ar-ap-bank', 'tab' => 'IP/OP Otomatis'] + $this->filters()))
            ->assertOk()->assertSee('IP · Invoice 1010')->assertSee('OP · Invoice 1020')
            ->assertSee('Penyimpanan draft dan approval FAROS belum siap')->assertSee('Penyimpanan konfirmasi API belum terpasang')
            ->assertDontSee('Buat usulan');
        Http::assertNothingSent();
    }

    public function test_workspace_explains_existing_sap_payment_journals_without_counting_them_as_api_receipts(): void
    {
        $this->prepareEvidence(existingPayments: true);
        $tab = ['module' => 'ar-ap-bank', 'tab' => 'IP/OP Otomatis'];
        $page = $this->actingAs($this->maker)->get(route('workspace.show', $tab + $this->filters()))
            ->assertOk()->assertSee('Seluruh 3 mutasi yang terverifikasi terkait IP/OP yang sudah tercatat di SAP')
            ->assertSee('Lihat Invoice &amp; Bank', false)->assertDontSee('Buat usulan')->assertDontSee('data-payment-api-receipt', false);
        if ($directory = getenv('FAROS_Z_PAYMENT_VISUAL_DIR')) {
            file_put_contents($directory.'/already-posted-findings.html', preg_replace(
                '/(name="_token" value="|name="csrf-token" content=")[^"]*/', '$1', $page->getContent()));
        }
        Http::assertNothingSent();
    }

    public function test_sap_history_only_shows_verified_api_receipts_with_the_original_payment_evidence(): void
    {
        if (! Schema::hasTable('payment_api_receipts')) {
            $this->markTestSkipped('Run the FAROS QA receipt migration before this test.');
        }
        $this->prepareEvidence();
        $filters = $this->filters();
        $workspace = route('workspace.show', ['module' => 'ar-ap-bank', 'tab' => 'IP/OP Otomatis'] + $filters);
        $this->actingAs($this->maker)->post(route('bank.z-payments.store'), $filters + ['invoice' => 'ar:10'])
            ->assertRedirect()->assertSessionMissing('control_error');
        $proposal = ZPaymentProposal::sole();
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $filters + ['version' => 1])
            ->assertRedirect()->assertSessionMissing('control_error');
        $this->actingAs($this->approver)->post($this->action($proposal, 'approve'), $filters + ['version' => 2])
            ->assertRedirect()->assertSessionMissing('control_error');
        $this->get($workspace)->assertOk()->assertSee('Belum ada konfirmasi API')->assertDontSee('data-payment-api-receipt', false);
        $this->postJson($this->submission($proposal), $filters)->assertStatus(503);
        $this->assertSame(0, PaymentApiReceipt::count());

        $this->travelTo(CarbonImmutable::parse('2026-11-02 16:10:00', 'Asia/Jakarta'));
        $confirmation = ['company_db' => 'Z_FAROS_DUMMY', 'payment_type' => 'IP',
            'request_id' => 'a71c5612-fdca-4e35-8a25-6ce95508b883', 'sap_doc_entry' => '820',
            'sap_doc_number' => '9820', 'sap_journal' => '7780'];
        $history = app(PaymentApiHistory::class);
        $history->recordConfirmed($this->approver, $this->account, $proposal->id, $confirmation);
        $history->recordConfirmed($this->approver, $this->account, $proposal->id, $confirmation);
        $this->assertSame(1, PaymentApiReceipt::count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'payment.api_posting_confirmed')->count());
        $this->assertCount(0, $history->read($this->approver, $this->account, '2026-11-01', '2026-11-01'));
        config(['z_payments.enabled' => false]);
        $page = $this->get($workspace)->assertOk()->assertSee('IP · DocNum 9820')
            ->assertSee('JE 7780')->assertSee('JE 2:0')->assertSee('1010 · DocEntry 10')
            ->assertSee('Rp 120.000')->assertSee('Rp 80.000')->assertSee('16:10:00');
        if ($directory = getenv('FAROS_Z_PAYMENT_VISUAL_DIR')) {
            file_put_contents($directory.'/api-history.html', preg_replace(
                '/(name="_token" value="|name="csrf-token" content=")[^"]*/', '$1', $page->getContent()));
        }

        $this->travelTo(CarbonImmutable::parse('2026-11-03 09:00:00', 'Asia/Jakarta'));
        $withoutSnapshot = route('workspace.show', ['module' => 'ar-ap-bank', 'tab' => 'IP/OP Otomatis',
            'period_end' => '2026-11-03'] + $filters);
        $this->get($withoutSnapshot)->assertOk()->assertSee('Snapshot FAROS yang mencakup periode')
            ->assertSee('IP · DocNum 9820');

        DB::table('payment_api_receipts')->where('proposal_id', $proposal->id)->update(['sap_doc_number' => '1111']);
        $this->get($workspace)->assertOk()->assertSee('Bukti konfirmasi API pembayaran tidak konsisten.')
            ->assertDontSee('data-payment-api-receipt', false);
        Http::assertNothingSent();
    }

    public function test_amount_match_without_invoice_link_is_insufficient_and_submission_requires_an_exact_dummy_name(): void
    {
        $this->prepareEvidence();
        $this->objects['Invoices'][0]['DocumentReferences'] = [];
        $this->sap = $this->snapshot();
        $this->denyNetwork();
        $findings = app(PaymentFindings::class)->read($this->maker, $this->account, '2026-11-01', '2026-11-02');
        $this->assertArrayNotHasKey('ar:10', $findings);
        Http::assertNothingSent();

        config(['z_payments.company_dbs' => ['ACTIVE_COMPANY', 'Z_ANOTHER_DUMMY']]);
        $scope = app(PaymentSubmissionScope::class);
        $this->assertFalse($scope->allowsCompanyDb('ACTIVE_COMPANY'));
        $this->assertFalse($scope->allowsCompanyDb('Z_FAROS_DUMMY'));
        $this->assertFalse($scope->allowsCompanyDb('z_another_dummy'));
        $this->assertTrue($scope->allowsCompanyDb('Z_ANOTHER_DUMMY'));
    }

    public function test_separately_allowed_company_cannot_open_another_sources_proposal(): void
    {
        $this->prepareEvidence();
        $this->actingAs($this->maker)->post(route('bank.z-payments.store'), $this->filters() + ['invoice' => 'ar:10'])
            ->assertRedirect()->assertSessionMissing('control_error');
        $proposal = ZPaymentProposal::sole();
        $security = app(SecurityAdministration::class);
        $company = $security->company($this->admin, ['company_code' => 'Z_SECOND_QA', 'company_name' => 'Second synthetic company']);
        $security->grantCompany($this->admin, $this->maker->id, $company->id, true, false);
        $security->grantCompany($this->admin, $this->reviewer->id, $company->id, true, false);
        $source = app(SapRegistry::class)->create($this->admin, [
            'company_id' => $company->id, 'environment' => 'Testing', 'company_db' => 'Z_SECOND_QA',
            'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => 'Z_SECOND_QA',
        ]);
        config(['z_payments.company_dbs' => ['Z_FAROS_DUMMY', 'Z_SECOND_QA']]);
        $account = $this->account->replicate();
        $account->forceFill(['company_id' => $company->id, 'sap_data_source_id' => $source->id, 'account_hash' => str_repeat('f', 64)]);
        $account->save();
        $other = array_replace($this->filters(), ['account_id' => $account->id]);
        $this->actingAs($this->reviewer)->post($this->action($proposal, 'review'), $other + ['version' => 1])->assertNotFound();
        $this->assertSame('draft', $proposal->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_prior_payment_already_in_outstanding_is_allowed_but_overlapping_application_date_blocks(): void
    {
        $this->prepareEvidence();
        $this->objects['Invoices'][0]['DocDate'] = '2026-10-31';
        $this->objects['Invoices'][0]['DocTotal'] = '250000';
        $this->objects['Invoices'][0]['PaidToDate'] = '50000';
        $this->objects['Invoices'][0]['DocumentReferences'][] = ['refObjType' => 'rot_IncomingPayments', 'refDocEntr' => 99];
        $this->objects['IncomingPayments'][] = ['DocEntry' => 99, 'DocDate' => '2026-10-31', 'DocCurrency' => 'IDR',
            'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO',
            'PaymentInvoices' => [['DocEntry' => 10, 'InvoiceType' => 'it_Invoice', 'SumApplied' => '50000']]];
        $this->sap = $this->snapshot();
        $this->denyNetwork();
        $service = app(PaymentFindings::class);
        $findings = $service->read($this->maker, $this->account, '2026-11-01', '2026-11-02');
        $this->assertSame('200000.0000', $findings['ar:10']['outstanding']);

        $this->objects['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate'] = '2026-11-01';
        $this->sap = $this->snapshot();
        $this->denyNetwork();
        $this->assertArrayNotHasKey('ar:10', $service->read($this->maker, $this->account, '2026-11-01', '2026-11-02'));
        Http::assertNothingSent();
    }

    public function test_explicit_payment_reference_to_the_matched_je_blocks_payment_even_without_an_invoice_application(): void
    {
        $this->prepareEvidence();
        $this->objects['IncomingPayments'][] = ['DocEntry' => 99, 'DocDate' => '2026-10-31', 'DocCurrency' => 'IDR',
            'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO', 'PaymentInvoices' => [],
            'DocumentReferences' => [['refObjType' => 'rot_JournalEntry', 'refDocEntr' => 2]]];
        $this->sap = $this->snapshot();
        $this->denyNetwork();

        $overview = app(PaymentFindings::class)->overview($this->maker, $this->account, '2026-11-01', '2026-11-02');
        $this->assertSame(['ap:20'], array_keys($overview['candidates']));
        $this->assertSame(2, $overview['payment_origin_mutations']);
        $this->actingAs($this->maker)->post(route('bank.z-payments.store'), $this->filters() + ['invoice' => 'ar:10'])
            ->assertRedirect()->assertSessionHas('control_error');
        $this->assertFalse(ZPaymentProposal::exists());
        Http::assertNothingSent();
    }

    public function test_closed_invoice_and_even_fractional_outstanding_mismatch_cannot_be_proposed(): void
    {
        $this->prepareEvidence();
        $this->objects['Invoices'][0]['DocumentStatus'] = 'bost_Close';
        $this->objects['PurchaseInvoices'][0]['DocTotal'] = '300000.0001';
        $this->sap = $this->snapshot();
        $this->denyNetwork();

        $overview = app(PaymentFindings::class)->overview($this->maker, $this->account, '2026-11-01', '2026-11-02');
        $this->assertSame([], $overview['candidates']);
        $this->assertSame(1, $overview['balance_mismatch_invoices']);
        $this->actingAs($this->maker)->get(route('bank.z-payments.index', $this->filters()))->assertOk()
            ->assertSee('1 invoice Open memiliki total alokasi yang berbeda dari saldo outstanding.')
            ->assertDontSee('Buat usulan');
        Http::assertNothingSent();
    }

    private function invoice(int $entry, int $journal, string $partner, string $total): array
    {
        return ['DocEntry' => $entry, 'DocNum' => 1000 + $entry, 'DocDate' => '2026-11-01',
            'DocCurrency' => 'IDR', 'CardCode' => $partner, 'CardName' => 'Synthetic '.$partner, 'Cancelled' => 'tNO',
            'Comments' => ($entry === 10 ? 'Catatan invoice AR ' : 'Catatan invoice AP ').(1000 + $entry),
            'DocumentStatus' => 'bost_Open', 'DocTotal' => $total, 'PaidToDate' => '0',
            'DocumentReferences' => [['refObjType' => 'rot_JournalEntry', 'refDocEntr' => $journal]]];
    }

    private function filters(): array
    {
        return ['account_id' => $this->account->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-02'];
    }

    private function action(ZPaymentProposal $proposal, string $action): string
    {
        return route('bank.z-payments.transition', ['proposal' => $proposal->id, 'action' => $action]);
    }

    private function submission(ZPaymentProposal $proposal): string
    {
        return route('bank.z-payments.submit', ['proposal' => $proposal->id]);
    }

    private function denyNetwork(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }
}
