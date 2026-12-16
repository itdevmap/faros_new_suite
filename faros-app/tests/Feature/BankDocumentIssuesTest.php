<?php

namespace Tests\Feature;

use App\Services\Intake\StatementIntake;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\BankDocumentIssues;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\SecurityAdministration;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankDocumentIssuesTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        ParallelTesting::resolveTokenUsing(fn () => 'bank-doc-issues-'.getmypid());
        config(['v2.command_center' => true, 'v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_approval' => false]);
        $this->financeFixture();
    }

    public function test_opposite_matches_come_from_signed_analysis_and_either_side_can_match_first(): void
    {
        $this->prepareEvidence();
        $this->analyze('2026-11-03');
        $beforeBank = array_column($this->issues()['sap'], null, 'line');
        $this->assertSame('AP · Matched', $beforeBank['3:0']['document_status']);
        $this->assertSame('Kandidat mutasi · perlu review', $beforeBank['3:0']['bank_status']);

        $services = app(ReconciliationWorkflow::class);
        $this->approvedCase($services->createBank($this->maker, $this->bankInput([
            ['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000'],
        ])));
        $this->autoMatch();

        $tables = ['reconciliation_cases', 'bank_allocations', 'reconciliation_snapshots', 'bank_match_results', 'bank_allocation_reservations'];
        $before = array_map(fn ($table) => DB::table($table)->count(), $tables);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $data = $this->issues();
        $bank = array_column($data['bank'], null, 'line');
        $sap = array_column($data['sap'], null, 'line');
        $this->assertSame(['2:0'], array_keys($bank));
        $this->assertSame('Bank · Matched', $bank['2:0']['bank_status']);
        $this->assertSame('AR · Belum Matched', $bank['2:0']['document_status']);
        $this->assertSame('200000.0000', $bank['2:0']['document_remaining']);
        $this->assertArrayNotHasKey('3:0', $sap);
        $this->assertSame('Belum Matched di Bank', $sap['4:0']['bank_status']);
        $this->assertSame('AP · Matched', $sap['4:0']['document_status']);
        $this->assertSame('50000.0000', $sap['4:0']['bank_remaining']);
        $this->assertSame('50000.0000', $sap['4:0']['sap_detail']['total']);
        $this->assertSame('50000.0000', $sap['4:0']['sap_detail']['references'][0]['allocations'][0]['amount']);
        $this->assertTrue($sap['4:0']['sap_detail']['references'][0]['verified']);
        $this->assertSame([], $bank['2:0']['sap_detail']['references']);
        $this->assertSame('Menunggu rekening koran', $sap['5:0']['bank_status']);
        $this->assertCount(2, $sap);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get($this->issuesUrl())->assertOk()
            ->assertSee('data-bank-document-columns', false)
            ->assertSee('data-bank-document-issues="bank"', false)
            ->assertSee('data-bank-document-issues="sap"', false)
            ->assertSee('AR · Belum Matched')->assertSee('AP · Matched')
            ->assertSee('Sisa AR/AP')->assertSee('Invoice AP #26110059')
            ->assertSee('Invoice AP · DocEntry 105')
            ->assertSee('Menunggu rekening koran')->assertSee('OP #301')
            ->assertSee('Customer Uji')->assertSee('Supplier Uji')
            ->assertSee('Jurnal pengeluaran pengujian')
            ->assertSee('Total payment SAP')->assertSee('Alokasi SAP')->assertSee('Terverifikasi AR/AP')
            ->assertSee('gl_key=4%3A0', false)->assertSee('document_key=20', false);
        $this->get($this->issuesUrl().'&sap_document_page=0')->assertSessionHasErrors('sap_document_page');
        Http::assertNothingSent();
        $this->assertSame($before, array_map(fn ($table) => DB::table($table)->count(), $tables));
    }

    public function test_auto_matched_bank_waits_for_same_cutoff_analysis_and_permissions(): void
    {
        $this->prepareEvidence();
        $this->analyze('2026-11-02');
        $this->autoMatch();
        $data = $this->issues();
        $bank = array_column($data['bank'], null, 'line');
        $this->assertSame('Bank · Auto Matched', $bank['2:0']['bank_status']);
        $this->assertSame('Menunggu bukti AR', $bank['2:0']['document_status']);
        $this->assertSame('Menunggu bukti AP', $bank['3:0']['document_status']);
        $this->assertSame('Invoice AP · DocEntry 100', $bank['3:0']['sap_detail']['references'][0]['label']);
        $this->assertFalse($bank['3:0']['sap_detail']['references'][0]['verified']);
        $this->assertSame('300000.0000', $bank['3:0']['sap_detail']['references'][0]['allocations'][0]['amount']);
        $this->assertSame([], $data['sap']);

        $viewer = $this->actor('finance_staff');
        DB::table('roles')->insertOrIgnore(['code' => 'qa_bank_only', 'label' => 'QA Bank only']);
        $role = DB::table('roles')->where('code', 'qa_bank_only')->value('id');
        DB::table('user_roles')->where('user_id', $viewer->id)->delete();
        DB::table('user_roles')->insert(['user_id' => $viewer->id, 'role_id' => $role]);
        DB::table('role_permissions')->insertOrIgnore(['role_id' => $role,
            'permission_id' => DB::table('permissions')->where('code', 'bank.match.view')->value('id')]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $viewer->id, $this->company->id, true, false);
        $data = app(BankDocumentIssues::class)->read($viewer, $this->account, $this->sap, '2026-11-01', '2026-11-03');
        $this->assertSame(['bank' => [], 'sap' => []], $data);

        $this->expectException(AuthorizationException::class);
        app(BankDocumentIssues::class)->read($this->admin, $this->account, $this->sap, '2026-11-01', '2026-11-03');
    }

    public function test_later_analysis_confirms_only_settlements_already_applied_at_bank_cutoff(): void
    {
        $this->prepareEvidence(laterLink: true);
        $this->analyze('2026-11-03');
        $service = app(BankDocumentIssues::class);
        $before = $service->read($this->maker, $this->account, $this->sap, '2026-11-01', '2026-11-02');
        $right = array_column($before['sap'], null, 'line');
        $this->assertSame('AP · Matched', $right['3:0']['document_status']);
        $this->assertSame('2026-11-03', $right['3:0']['document_cutoff']);
        // This OP posted on November 2, with its invoice application dated November 3.
        $this->assertArrayNotHasKey('4:0', $right);

        $this->autoMatch();
        $after = $service->read($this->maker, $this->account, $this->sap, '2026-11-01', '2026-11-02');
        $left = array_column($after['bank'], null, 'line');
        $this->assertSame('Menunggu bukti AR', $left['2:0']['document_status']);
        $this->assertArrayNotHasKey('3:0', $left);
        $this->assertSame([], $after['sap']);
    }

    public function test_unfiltered_issue_tab_shows_findings_immediately_with_multiple_accounts(): void
    {
        $other = app(StatementIntake::class)->account($this->admin, [
            'company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing',
            'bank_code' => 'QA_ANOTHER', 'account_number' => 'QA00005678', 'currency_code' => 'IDR', 'gl_account' => 'BANK_SECOND',
        ]);
        $this->prepareEvidence();
        $this->analyze('2026-11-02');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get('/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue']))
            ->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['account']->id === $this->account->id
                && $issues['from'] === $this->statement->period_start && $issues['until'] === $this->statement->period_end
                && $issues['sap']->total() > 0)
            ->assertSee('value="'.$other->id.'"', false)
            ->assertSeeInOrder(['Selisih Bank ↔ Dokumen SAP', 'Bank Matched, AR/AP belum terhubung', 'AR/AP Matched, Bank belum terhubung', 'Antrean Selisih &amp; Issue'], false);
        $this->get($this->issuesUrl().'&document_period=latest')
            ->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['until'] === $this->statement->period_end)
            ->assertSee('Periode tersedia');
    }

    public function test_explicit_issue_period_is_kept_with_multiple_accounts_without_building_monitoring(): void
    {
        app(StatementIntake::class)->account($this->admin, [
            'company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing',
            'bank_code' => 'A_QA_ANOTHER', 'account_number' => 'QA00005678', 'currency_code' => 'IDR', 'gl_account' => 'BANK_SECOND',
        ]);
        $this->prepareEvidence();
        $this->analyze('2026-11-02');
        $this->partialMock(\App\Services\Reconciliation\BankMonitoringProjection::class, function ($projection) {
            $projection->shouldNotReceive('read', 'activity');
        });

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue', 'period_start' => '2026-11-02', 'period_end' => '2026-11-02']);
        $this->get($url)->assertOk()
            ->assertViewHas('start', '2026-11-02')->assertViewHas('end', '2026-11-02')
            ->assertViewHas('documentIssues', fn ($issues) => $issues['account']->id === $this->account->id
                && $issues['from'] === '2026-11-02' && $issues['until'] === '2026-11-02'
                && $issues['sap']->total() > 0
                && $issues['sap']->getCollection()->every(fn ($row) => $row['date'] === '2026-11-02'));
        $this->get($url.'&sap_document_page=2')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['from'] === '2026-11-02' && $issues['until'] === '2026-11-02');
        $this->get('/workspace/bank?'.http_build_query([
            'tab' => 'Selisih & Issue', 'account_id' => $this->account->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-02',
        ]))->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['from'] === '2026-12-01' && $issues['until'] === '2026-12-02')
            ->assertSee('Snapshot SAP belum mencakup periode ini');
    }

    public function test_issue_date_validation_leaves_both_filters_available_to_correct(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get('/workspace/bank?'.http_build_query([
            'tab' => 'Selisih & Issue', 'account_id' => $this->account->id, 'period_start' => '2026-11-03', 'period_end' => '2026-11-01',
        ]))->assertOk()
            ->assertSee('Tanggal Dari harus sama dengan atau sebelum tanggal Sampai.')
            ->assertSee('name="period_start" value="2026-11-03"', false)
            ->assertSee('name="period_end" value="2026-11-01"', false)
            ->assertSee('Tampilkan selisih')->assertSee('Terapkan');
    }

    public function test_manual_journal_from_verified_ap_reconciliation_qualifies_when_it_has_a_bank_leg(): void
    {
        $objects = $this->apObjects();
        $objects['VendorPayments'] = [];
        $objects['JournalEntries'][2] = array_replace($objects['JournalEntries'][2], [
            'OriginalJournal' => 'ttJournalEntry', 'Original' => 3, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
        ]);
        $objects['InternalReconciliations'] = [$this->apIr(701, '300000', '30', 3, 3, 1)];
        $this->sap = $this->snapshot($objects, '2026-10-20', '2026-11-03');
        $this->analyzeModule(ApAnalysis::class, '2026-11-03');

        $right = array_column($this->issues()['sap'], null, 'line');
        $this->assertSame('AP · Matched', $right['3:0']['document_status']);
        $this->assertSame(['Invoice AP #100'], array_column($right['3:0']['links'], 'label'));
        $this->autoMatch();
        $this->assertArrayNotHasKey('3:0', array_column($this->issues()['sap'], null, 'line'));
    }

    private function issuesUrl(): string
    {
        return '/workspace/bank?'.http_build_query([
            'tab' => 'Selisih & Issue', 'account_id' => $this->account->id,
            'period_start' => '2026-11-01', 'period_end' => '2026-11-03',
        ]);
    }

    private function prepareEvidence(bool $laterLink = false): void
    {
        $ar = $this->arObjects();
        $ap = $this->apObjects();
        $this->objects = $ar + ['PurchaseInvoices' => $ap['PurchaseInvoices'], 'PurchaseCreditNotes' => [], 'VendorPayments' => $ap['VendorPayments'],
            'DownPayments' => [], 'PurchaseDownPayments' => []];
        $this->objects['JournalEntries'][2] = $ap['JournalEntries'][2];
        $this->objects['JournalEntries'][] = $ap['JournalEntries'][3];
        $this->objects['JournalEntries'][1] += [
            'UseAutoStorno' => 'tNO', 'StornoDate' => null,
        ];
        $this->objects['JournalEntries'][2] += [
            'UseAutoStorno' => 'tNO', 'StornoDate' => null,
        ];
        $this->objects['IncomingPayments'][0] = array_replace($this->objects['IncomingPayments'][0], [
            'DocType' => 'rCustomer', 'TransferAccount' => 'BANK_GL', 'TransferSum' => '200000',
            'CashSum' => '0', 'PaymentAccounts' => [], 'PaymentInvoices' => [], 'CardName' => 'Customer Uji',
        ]);
        $this->objects['VendorPayments'][0] = array_replace($this->objects['VendorPayments'][0], [
            'DocType' => 'rSupplier', 'TransferAccount' => 'BANK_GL', 'TransferSum' => '300000', 'CashSum' => '0', 'PaymentAccounts' => [],
        ]);
        foreach ([4 => '2026-11-02', 5 => '2026-11-03'] as $journal => $date) {
            $entry = $journal + 26;
            $invoice = $journal + 100;
            $this->objects['PurchaseInvoices'][] = array_replace($ap['PurchaseInvoices'][0], [
                'DocEntry' => $invoice, 'TransNum' => $invoice, 'DocTotal' => '50000',
            ] + ($journal === 4 ? ['DocNum' => 26110059] : []));
            $this->objects['JournalEntries'][] = ['JdtNum' => $invoice, 'ReferenceDate' => '2026-10-31',
                'OriginalJournal' => 'ttAPInvoice', 'Original' => $invoice, 'JournalEntryLines' => [
                    ['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '0', 'Credit' => '50000'],
                    ['Line_ID' => 1, 'AccountCode' => 'EXPENSE', 'Debit' => '50000', 'Credit' => '0'],
                ]];
            $this->objects['VendorPayments'][] = ['DocEntry' => $entry, 'DocNum' => $journal + 297, 'DocType' => 'rSupplier',
                'DocDate' => $date, 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_VENDOR', 'CardName' => 'Supplier Uji', 'Cancelled' => 'tNO',
                'TransferAccount' => 'BANK_GL', 'TransferSum' => '50000', 'CashSum' => '0', 'CreditSum' => '0', 'CheckSum' => '0', 'PaymentAccounts' => [],
                'PaymentInvoices' => [array_replace($ap['VendorPayments'][0]['PaymentInvoices'][0], [
                    'DocEntry' => $invoice, 'DocNum' => $journal + 297, 'LinkDate' => $laterLink && $journal === 4 ? '2026-11-03' : $date, 'SumApplied' => '50000',
                ])]];
            $this->objects['JournalEntries'][] = ['JdtNum' => $journal, 'ReferenceDate' => $date, 'OriginalJournal' => 'ttVendorPayment',
                'Original' => $entry, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [
                    ['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '0', 'Credit' => '50000', 'LineMemo' => 'Jurnal pengeluaran pengujian'],
                    ['Line_ID' => 1, 'AccountCode' => 'AP_GL', 'Debit' => '50000', 'Credit' => '0', 'ShortName' => 'TEST_VENDOR'],
                ]];
        }
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
    }

    private function autoMatch(): void
    {
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ]);
        $matching->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
    }

    private function analyze(string $cutoff): void
    {
        foreach ([ArAnalysis::class, ApAnalysis::class] as $class) {
            $this->analyzeModule($class, $cutoff);
        }
    }

    private function analyzeModule(string $class, string $cutoff): void
    {
        $analysis = app($class);
        $run = $analysis->request($this->maker, [
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => $cutoff, 'currency' => 'IDR', 'request_key' => (string) Str::uuid(),
        ], false);
        $analysis->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->reason_code ?? '');
    }

    private function issues(): array
    {
        return app(BankDocumentIssues::class)->read($this->maker, $this->account, $this->sap, '2026-11-01', '2026-11-03');
    }
}
