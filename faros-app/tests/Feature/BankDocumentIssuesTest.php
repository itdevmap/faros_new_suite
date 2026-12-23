<?php

namespace Tests\Feature;

use App\Jobs\WarmBankIssueEvidence;
use App\Services\Intake\StatementIntake;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\BankDocumentIssues;
use App\Services\Reconciliation\BankIssueSnapshot;
use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\SecurityAdministration;
use DOMDocument;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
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
        $this->assertSame('50000.0000', $sap['4:0']['sap_detail']['references'][0]['related_amount']);
        $this->assertSame([], $bank['2:0']['sap_detail']['references']);
        $this->assertSame('Menunggu rekening koran', $sap['5:0']['bank_status']);
        $this->assertSame('Lengkapi rekening koran', $sap['5:0']['recommendation']['title']);
        $this->assertSame('2026-11-02', $sap['5:0']['bank_covered_until']);
        $this->assertSame('Tanggal jurnal 3 Nov 2026 belum tercakup rekening koran yang disetujui. Cakupan tersedia sampai 2 Nov 2026.', $sap['5:0']['recommendation']['reason']);
        $this->assertSame('Periksa akun lawan', $bank['2:0']['recommendation']['title']);
        $this->assertSame('Tanpa dokumen tujuan', $bank['2:0']['display_status']);
        $this->assertCount(2, $sap);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = $this->issuesUrl();
        $this->get($url)->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['rows']->total() === 0)
            ->assertSee('Temuan Rekonsiliasi Bank')
            ->assertSee('0 temuan')
            ->assertSee('Tidak ada invoice Open yang memenuhi kriteria pada filter ini.')
            ->assertDontSee('mutasi pada rekening ini sudah cocok penuh')
            ->assertDontSee('data-bank-document-table', false);
        $this->get($url.'&document_issue_side=bank&document_issue_group=coverage')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['rows']->total() === 0);
        $this->get($url.'&sap_document_page=0')->assertSessionHasErrors('sap_document_page');
        $this->get($url.'&invoice_module=invalid')->assertSessionHasErrors('invoice_module');
        Http::assertNothingSent();
        $this->assertSame($before, array_map(fn ($table) => DB::table($table)->count(), $tables));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_open_ap_invoice_with_the_same_outstanding_as_the_mutation_is_visible(bool $deferEvidence): void
    {
        $this->prepareEvidence();
        $this->objects['PurchaseInvoices'][0] = array_replace($this->objects['PurchaseInvoices'][0], [
            'DocNum' => 26110001, 'DocTotal' => '600000', 'PaidToDate' => '300000', 'DocumentStatus' => 'bost_Open',
        ]);
        $this->objects['VendorPayments'][0]['DocNum'] = 26120001;
        $this->objects['JournalEntries'][3]['JournalEntryLines'][0]['Credit'] = '600000';
        $this->objects['JournalEntries'][3]['JournalEntryLines'][1]['Debit'] = '600000';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $run = $this->analyzeModule(ApAnalysis::class, '2026-11-03');
        $invoice = app(ApAnalysis::class)->document(\App\Models\ApDocumentResult::where('ap_analysis_run_id', $run->id)
            ->where('family', 'PurchaseInvoices')->where('source_key', '100')->sole());
        $this->assertSame('OPEN', $invoice['sap_status']);
        $this->assertSame('300000.0000', $invoice['portfolio']['open']);
        $this->autoMatch();

        $before = DB::table('bank_allocations')->count();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = str_replace('Selisih+%26+Issue', 'Temuan', $this->issuesUrl()).'&invoice_module=ap';
        if ($deferEvidence) {
            config(['v2.bank_async_display' => true, 'queue.default' => 'database']);
            Queue::fake();
            DB::enableQueryLog();
            try {
                $this->get($url)->assertOk()->assertSee('Bukti SAP sedang diperiksa')
                    ->assertSee('Muat ulang temuan')
                    ->assertDontSee('0 temuan')
                    ->assertDontSee('Tidak ada invoice Open yang memenuhi kriteria pada filter ini.');
                $this->assertFalse(collect(DB::getQueryLog())->contains(
                    fn ($query) => str_contains($query['query'], 'sap_snapshot_rows'),
                ));
            } finally {
                DB::disableQueryLog();
            }
            Queue::assertPushedOn(app(\App\Services\Reconciliation\DashboardRuntime::class)->findingsQueue(), WarmBankIssueEvidence::class);
            $queued = Queue::pushed(WarmBankIssueEvidence::class)->sole();
            $this->assertSame($this->maker->id, $queued->actorId);
            $this->assertSame($this->sap->id, $queued->snapshotId);
            $this->assertSame('ap', $queued->invoiceModule);

            app(BankIssueSnapshot::class)->read($this->account, $this->sap, $queued->until);
            $this->get($url)->assertOk()->assertSee('Bukti SAP sedang diperiksa')
                ->assertDontSee('Invoice AP #26110001');
            $this->get($url, ['X-Faros-Bank-Issues' => '1'])->assertNoContent();
            $queued->handle(app(BankDocumentIssues::class));
            $prepared = app(BankDocumentIssues::class)->displayInvoiceLinks(
                $this->maker, $this->account, $this->sap, $queued->from, $queued->until, 'ap', cacheOnly: true,
            );
            $this->assertNotNull($prepared);
            $this->assertCount(1, $prepared['items']);
            $this->assertNull(app(BankDocumentIssues::class)->displayInvoiceLinks(
                $this->maker, $this->account, $this->sap, $queued->from, $queued->until, 'ar', cacheOnly: true,
            ));
            $queued->markQueued();
            $this->get($url, ['X-Faros-Bank-Issues' => '1'])->assertOk()
                ->assertSee('Invoice AP #26110001')->assertDontSee('v3-sidebar')
                ->assertSee('data-bank-issue-result', false)
                ->assertDontSee('data-bank-issue-pending', false);
            $queued->clearPreparation();
        }
        $response = $this->get($url)
            ->assertOk()->assertSee('Temuan Rekonsiliasi Bank')
            ->assertSee('Invoice Open terkait')->assertSee('Cocok otomatis')
            ->assertSee('JE 3:0')->assertSee('Invoice AP #26110001')->assertSee('Rp 300.000')
            ->assertViewHas('documentIssues', fn ($issues) => $issues['rows']->total() === 1);
        $row = $response->viewData('documentIssues')['rows']->first();
        $response->assertSee('data-bank-open-invoice', false)->assertSee('Outstanding SAP');
        $this->assertSame('OPEN', $row['invoice_observations'][0]['sap_status']);
        $this->assertSame('300000.0000', $row['invoice_observations'][0]['outstanding']);
        $this->assertSame([$this->tx[1]->id], array_column($row['bank_transactions'], 'id'));
        $this->assertSame($row['bank_transactions'][0]['amount'], $row['invoice_observations'][0]['outstanding']);
        $this->assertSame($invoice['portfolio']['as_of'], $row['invoice_observations'][0]['balance_date']);
        $html = new DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = new DOMXPath($html);
        $invoiceUrl = $links->evaluate('string((//*[@data-bank-open-invoice]/a/@href)[1])');
        $journalUrl = $links->evaluate('string((//tr[@data-bank-document-module="ap"]//a[normalize-space(.)="JE 3:0"]/@href)[1])');
        $this->assertNotSame('', $invoiceUrl);
        $this->assertNotSame('', $journalUrl);
        $this->assertSame('', $links->evaluate('string((//dialog//a[normalize-space(.)="OP #26120001"]/@href)[1])'));
        $response->assertSee('OP #26120001');
        $this->get($invoiceUrl)->assertOk()->assertViewHas('tab', 'Daftar Invoice')
            ->assertViewHas('selectedData', fn ($doc) => $doc['family'] === 'PurchaseInvoices' && $doc['doc_num'] === '26110001');
        $matchingResponse = $this->get($journalUrl)->assertOk()->assertViewHas('tab', 'Matching')->assertViewHas('glKey', '3:0');
        $focusedResponse = $this->get($url.'&bank_transaction_id='.$this->tx[1]->id)->assertOk()
            ->assertSee('Kembali ke Matching')->assertSee('Semua temuan')
            ->assertViewHas('documentIssues', fn ($issues) => $issues['selectedTransaction']->id === $this->tx[1]->id && $issues['rows']->total() === 1);
        $this->get($url.'&bank_transaction_id='.$this->tx[0]->id)->assertOk()
            ->assertSee('Tidak ada temuan invoice Open dengan outstanding sesuai nominal mutasi ini.')
            ->assertViewHas('documentIssues', fn ($issues) => $issues['rows']->total() === 0);
        $this->get($url.'&bank_transaction_id='.Str::uuid())->assertNotFound();
        if ($directory = getenv('FAROS_BANK_NAV_VISUAL_DIR')) {
            file_put_contents($directory.'/matching.html', $matchingResponse->getContent());
            file_put_contents($directory.'/findings.html', $focusedResponse->getContent());
        }
        $this->get($this->issuesUrl().'&invoice_module=ar')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['rows']->total() === 0);
        $this->assertSame($before, DB::table('bank_allocations')->count());
    }

    public function test_mutations_without_sap_evidence_are_not_invoice_findings(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get($this->issuesUrl())->assertOk()
            ->assertSee('Snapshot SAP belum mencakup periode ini.')
            ->assertDontSee('data-bank-document-table', false);
    }

    public function test_unmatched_bank_activity_does_not_queue_sap_evidence_for_findings(): void
    {
        $this->prepareEvidence();
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        config(['v2.bank_async_display' => true, 'queue.default' => 'database']);
        Queue::fake();
        $this->mock(BankIssueSnapshot::class)->shouldNotReceive('read');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get($this->issuesUrl())->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['matchedTransactions'] === 0 && $issues['rows']->total() === 0)
            ->assertDontSee('data-bank-issue-pending', false);
        Queue::assertNotPushed(WarmBankIssueEvidence::class);
    }

    public function test_findings_beyond_the_default_memory_budget_are_handed_off_once(): void
    {
        config(['sap.snapshot_financial_max_bytes' => null]);
        Queue::fake();
        $this->mock(BankDocumentIssues::class)->shouldReceive('displayInvoiceLinks')
            ->twice()->andThrow(new \DomainException('RECON_SNAPSHOT_MEMORY_BUDGET'));
        $job = (new WarmBankIssueEvidence($this->maker->id, $this->account->id, $this->sap->id, '2026-11-01', '2026-11-02', null))
            ->onQueue(app(\App\Services\Reconciliation\DashboardRuntime::class)->findingsQueue());

        $job->handle(app(BankDocumentIssues::class));
        $larger = Queue::pushed(WarmBankIssueEvidence::class)->sole();
        $this->assertSame(config('v2.display_queue', 'reconciliation_display'), $larger->queue);
        $this->assertNotSame($job->uniqueId(), $larger->uniqueId());
        $this->assertTrue($job->isPreparing());
        $this->assertNull($job->preparationError());

        try {
            $larger->handle(app(BankDocumentIssues::class));
            $this->fail('The larger worker must surface an exhausted memory budget.');
        } catch (\RuntimeException $error) {
            $larger->failed($error);
        }

        Queue::assertPushedTimes(WarmBankIssueEvidence::class, 1);
        $this->assertFalse($job->isPreparing());
        $this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET', $job->preparationError());
    }

    #[TestWith([null, 1])]
    #[TestWith(['2026-11-02', 0])]
    public function test_findings_reuse_a_later_matching_run_but_keep_the_application_date_filter(?string $linkDate, int $expected): void
    {
        $this->prepareEvidence();
        $this->objects['Invoices'][0] = array_replace($this->objects['Invoices'][0], [
            'DocumentStatus' => 'bost_Open', 'DocTotal' => '400000', 'PaidToDate' => '200000',
        ]);
        $this->objects['IncomingPayments'][0]['PaymentInvoices'] = [array_filter([
            'DocEntry' => 10, 'InvoiceType' => 'it_Invoice', 'SumApplied' => '200000', 'LinkDate' => $linkDate,
        ], fn ($value) => $value !== null)];
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->autoMatch();

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/bank?'.http_build_query([
            'tab' => 'Temuan', 'account_id' => $this->account->id,
            'period_start' => '2026-11-01', 'period_end' => '2026-11-01', 'invoice_module' => 'ar',
        ]);
        $this->get($url)->assertOk()->assertViewHas('documentIssues', fn ($issues) =>
            $issues['matchedTransactions'] === 1 && $issues['rows']->total() === $expected
        );
    }

    public function test_missing_invoice_keeps_the_empty_view_compact(): void
    {
        $this->prepareEvidence();
        $this->objects['IncomingPayments'][0]['PaymentInvoices'] = [[
            'DocEntry' => 999, 'InvoiceType' => 'it_Invoice', 'SumApplied' => '200000',
        ]];
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->autoMatch();

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get($this->issuesUrl().'&invoice_module=ar')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['missingInvoices'] === 1 && $issues['rows']->total() === 0)
            ->assertSee('0 temuan')
            ->assertDontSee('invoice yang dirujuk pembayaran belum ada di snapshot SAP');
        $this->get($this->issuesUrl().'&invoice_module=ap')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['missingInvoices'] === 0)
            ->assertDontSee('invoice yang dirujuk pembayaran belum ada di snapshot SAP');
    }

    #[TestWith(['200000', true])]
    #[TestWith(['100000', false])]
    #[TestWith(['200000', false, '200000'])]
    #[TestWith(['200000', false, '400000.25', 'zeroBalances'])]
    #[TestWith(['200000', false, null, 'unknownBalances'])]
    #[TestWith(['200000', false, '200000.25', null, 'bost_Close'])]
    public function test_ar_native_invoice_link_requires_full_matching_open_status_and_exact_outstanding(
        string $amount, bool $visible, ?string $paid = '200000.25', ?string $excludedCount = null,
        string $sapStatus = 'bost_Open',
    ): void
    {
        $this->prepareEvidence();
        $this->objects['Invoices'][0] = array_replace($this->objects['Invoices'][0], [
            'DocNum' => 26110010, 'DocumentStatus' => $sapStatus, 'DocTotal' => '400000.25', 'PaidToDate' => $paid,
        ]);
        $this->objects['IncomingPayments'][0]['TransferSum'] = $amount;
        $this->objects['IncomingPayments'][0]['PaymentInvoices'] = [[
            'DocEntry' => 10, 'InvoiceType' => 'it_Invoice', 'SumApplied' => $amount, 'LinkDate' => '2026-11-01',
        ]];
        $this->objects['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = $amount;
        $this->objects['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = $amount;
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([
            ['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => $amount],
        ])));

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $response = $this->get($this->issuesUrl().'&invoice_module=ar')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['rows']->total() === ($visible ? 1 : 0));
        if ($visible) {
            $response->assertSee('Invoice AR #26110010')->assertSee('JE 2:0')->assertSee('Rp 200.000');
        } else {
            $response->assertDontSee('Invoice AR #26110010');
        }
        if ($excludedCount !== null) {
            $response->assertViewHas('documentIssues', fn ($issues) => $issues[$excludedCount] === 1);
            $response->assertDontSee('invoice Open dengan saldo SAP nol')
                ->assertDontSee('invoice Open dengan outstanding SAP belum terverifikasi');
        }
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
        $this->assertSame('Invoice AP · DocNum belum tersedia', $bank['3:0']['sap_detail']['references'][0]['label']);
        $this->assertFalse($bank['3:0']['sap_detail']['references'][0]['verified']);
        $this->assertNull($bank['3:0']['sap_detail']['references'][0]['reference_issue']);
        $this->assertSame('300000.0000', $bank['3:0']['sap_detail']['references'][0]['allocations'][0]['amount']);
        $this->assertSame('300000.0000', $bank['3:0']['sap_detail']['references'][0]['related_amount']);
        $this->assertSame([], $bank['3:0']['sap_detail']['references'][0]['verified_applications']);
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
        $this->assertSame(['bank' => [], 'sap' => [], 'direct_gl' => []], $data);

        $this->expectException(AuthorizationException::class);
        app(BankDocumentIssues::class)->read($this->admin, $this->account, $this->sap, '2026-11-01', '2026-11-03');
    }

    public function test_issue_explains_why_an_exact_bank_candidate_with_a_different_partner_remains_open(): void
    {
        $this->prepareEvidence();
        $this->objects['IncomingPayments'][0]['CardName'] = 'Test Payment';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->analyzeModule(ApAnalysis::class, '2026-11-03');
        $this->autoMatch();

        $issue = array_column($this->issues()['sap'], null, 'line')['3:0'];
        $this->assertSame('AP · Matched', $issue['document_status']);
        $this->assertSame('Kandidat mutasi · perlu review', $issue['bank_status']);
        $this->assertSame([], $issue['bank_transactions']);
        $this->assertSame($this->tx[1]->id, $issue['bank_candidates'][0]['id']);
        $this->assertSame('conflict', $issue['bank_candidates'][0]['partner_check']);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get($this->issuesUrl())->assertOk()->assertDontSee('JE 3:0');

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

    public function test_bank_workspace_prepares_snapshot_once_for_findings_across_dates_and_rechecks_changed_rows(): void
    {
        $this->prepareEvidence();
        $this->partialMock(SnapshotEvidence::class)->shouldReceive('readBank')->once()->passthru();
        $reader = app(BankIssueSnapshot::class);
        app(BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', linesOnly: true);
        $first = $reader->read($this->account, $this->sap, '2026-11-02', defer: true);
        $second = $reader->read($this->account, $this->sap, '2026-11-03', defer: true);
        $this->assertSame($first['objects'], $second['objects']);

        $limit = config('sap.snapshot_financial_max_bytes', 16 * 1024 * 1024);
        config(['sap.snapshot_financial_max_bytes' => 1]);
        try {
            $reader->read($this->account, $this->sap, '2026-11-03', defer: true);
            $this->fail('Cached projection exceeds the configured budget');
        } catch (\DomainException $exception) {
            $this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET', $exception->getMessage());
        } finally {
            config(['sap.snapshot_financial_max_bytes' => $limit]);
        }

        $row = \App\Models\SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->firstOrFail();
        $extra = $row->replicate();
        $extra->object_type = 'UnknownEvidenceFamily';
        try {
            $extra->save();
            $this->fail('Published source membership accepted an extra row');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertSame('45000', $error->errorInfo[0]);
        }
        $this->assertSame($first['objects'], $reader->read($this->account, $this->sap, '2026-11-03')['objects']);
    }

    public function test_verified_ap_manifest_cannot_be_reused_after_an_extra_result_row(): void
    {
        $this->prepareEvidence();
        $this->analyze('2026-11-03');
        $this->assertArrayHasKey('3:0', array_column($this->issues()['sap'], null, 'line'));
        $this->assertArrayHasKey('3:0', array_column($this->issues()['sap'], null, 'line'));

        $run = \App\Models\ApAnalysisRun::where('sap_data_source_id', $this->source->id)->where('status', 'completed')->sole();
        $row = \App\Models\ApDocumentResult::where('ap_analysis_run_id', $run->id)->firstOrFail();
        $extra = $row->replicate();
        $extra->id = (string) Str::uuid();
        $extra->source_key = 'EXTRA-AP-ROW';
        try {
            $extra->save();
            $this->fail('Published analysis membership accepted an extra row');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertSame('45000', $error->errorInfo[0]);
        }
        $this->assertArrayHasKey('3:0', array_column($this->issues()['sap'], null, 'line'));
    }

    public function test_explicit_issue_period_is_kept_with_multiple_accounts_without_building_monitoring(): void
    {
        app(StatementIntake::class)->account($this->admin, [
            'company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing',
            'bank_code' => 'A_QA_ANOTHER', 'account_number' => 'QA00005678', 'currency_code' => 'IDR', 'gl_account' => 'BANK_SECOND',
        ]);
        $this->prepareEvidence();
        $this->objects['PurchaseInvoices'][0] = array_replace($this->objects['PurchaseInvoices'][0], [
            'DocumentStatus' => 'bost_Open', 'DocTotal' => '600000', 'PaidToDate' => '300000',
        ]);
        $this->objects['JournalEntries'][3]['JournalEntryLines'][0]['Credit'] = '600000';
        $this->objects['JournalEntries'][3]['JournalEntryLines'][1]['Debit'] = '600000';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->analyze('2026-11-02');
        $this->autoMatch();
        $this->partialMock(\App\Services\Reconciliation\BankMonitoringProjection::class, function ($projection) {
            $projection->shouldNotReceive('read', 'activity', 'taskCount');
        });

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue', 'period_start' => '2026-11-02', 'period_end' => '2026-11-02']);
        $this->get($url.'&invoice_module=ap&sap_document_page=2')
            ->assertOk()
            ->assertViewHas('start', '2026-11-02')->assertViewHas('end', '2026-11-02')
            ->assertViewHas('documentIssues', function ($issues) {
                $this->assertSame($this->account->id, $issues['account']->id);
                $this->assertGreaterThan(0, $issues['rows']->total(), json_encode(['from' => $issues['from'], 'until' => $issues['until'], 'keys' => array_keys($issues)]));
                $this->assertSame(['2026-11-02'], $issues['rows']->getCollection()->pluck('date')->unique()->values()->all());
                return true;
            })
            ->assertSee('data-bank-document-observations', false)
            ->assertDontSee('data-bank-issues-table', false);
        $this->get($url.'&document_period=latest')->assertOk()
            ->assertViewHas('documentIssues', fn ($issues) => $issues['until'] === $this->statement->period_end);
        $this->get('/workspace/bank?'.http_build_query(['tab' => 'Selisih & Issue', 'document_period' => 'latest']))
            ->assertOk()->assertViewHas('documentIssues', fn ($issues) => $issues['account']->id === $this->account->id
                && $issues['from'] === $this->statement->period_start && $issues['until'] === $this->statement->period_end);
        $this->get('/workspace/bank?'.http_build_query([
            'tab' => 'Selisih & Issue', 'account_id' => $this->account->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-02',
        ]))->assertOk()
            ->assertViewHas('start', '2026-12-01')->assertViewHas('end', '2026-12-02')
            ->assertSee('Snapshot SAP belum mencakup periode ini.');
    }

    public function test_issue_date_validation_preserves_dates_for_correction(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get('/workspace/bank?'.http_build_query([
            'tab' => 'Selisih & Issue', 'account_id' => $this->account->id, 'period_start' => '2026-11-03', 'period_end' => '2026-11-01',
        ]))->assertOk()
            ->assertSee('Tanggal Dari harus sama dengan atau sebelum tanggal Sampai.')
            ->assertSee('name="period_start" value="2026-11-03"', false)
            ->assertSee('name="period_end" value="2026-11-01"', false)
            ->assertSee('Tampilkan temuan');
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
        $this->assertSame('300000.0000', $right['3:0']['sap_detail']['references'][0]['related_amount']);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $catalog = '/bank/allocation-documents?'.http_build_query([
            'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'bank_transaction_id' => $this->tx[1]->id, 'cutoff' => '2026-11-03',
        ]);
        $journals = $this->getJson($catalog.'&type=JE')->assertOk()->json('rows');
        $journal = collect($journals)->firstWhere('gl_key', '3:0');
        $this->assertNotNull($journal);
        $related = $this->getJson($catalog.'&journal_document='.$journal['id'])
            ->assertOk()->assertJsonCount(1, 'invoice_links')->assertJsonPath('invoice_links.0.label', 'Invoice AP #100')
            ->json('invoice_links.0.url');
        $this->get($related)->assertOk()->assertViewHas('selectedData', fn ($doc) => $doc['family'] === 'PurchaseInvoices');
        $this->autoMatch();
        $this->assertArrayNotHasKey('3:0', array_column($this->issues()['sap'], null, 'line'));
        $this->assertSame([], $this->issues()['direct_gl']);
    }

    public function test_matched_manual_gl_journal_is_classified_separately_from_invoice_issues(): void
    {
        $this->prepareEvidence();
        $this->objects['ChartOfAccounts'][] = ['Code' => 'INCOME', 'Currency' => 'IDR', 'Name' => 'Pendapatan lain'];
        $this->objects['IncomingPayments'] = [];
        $journal = &$this->objects['JournalEntries'][1];
        $journal['OriginalJournal'] = 'ttJournalEntry';
        $journal['Original'] = 2;
        $journal['JournalEntryLines'][0]['ShortName'] = 'BANK_GL';
        $journal['JournalEntryLines'][1]['AccountCode'] = 'INCOME';
        $journal['JournalEntryLines'][1]['ShortName'] = 'INCOME';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');

        $this->assertSame([], $this->issues()['direct_gl']);
        $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([
            ['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000'],
        ])));
        $data = $this->issues();
        $this->assertArrayNotHasKey('2:0', array_column($data['bank'], null, 'line'));
        $this->assertSame(['2:0'], array_column($data['direct_gl'], 'line'));
        $this->assertSame('Pendapatan lain', $data['direct_gl'][0]['sap_detail']['counter_account_name']);

    }

    public function test_bank_issues_classify_outgoing_customer_payment_by_cash_direction_and_accept_matched_manual_journal(): void
    {
        $this->prepareEvidence();
        $this->objects['IncomingPayments'] = [];
        $journal = &$this->objects['JournalEntries'][1];
        $journal['OriginalJournal'] = 'ttJournalEntry';
        $journal['Original'] = 2;
        $this->objects['VendorPayments'][0] = array_replace($this->objects['VendorPayments'][0], [
            'DocType' => 'rCustomer', 'CardCode' => 'TEST_CUSTOMER', 'PaymentInvoices' => [],
        ]);
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([
            ['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000'],
            ['bank_transaction_id' => $this->tx[1]->id, 'gl_key' => '3:0', 'amount' => '300000'],
        ])));

        $data = $this->issues();
        $bank = array_column($data['bank'], null, 'line');
        $this->assertSame(['3:0'], array_keys($bank));
        $this->assertSame('Customer', $bank['3:0']['sap_detail']['partner_label']);
        $this->assertSame('ap', $bank['3:0']['cash_flow_module']);
        $this->assertSame('payment_without_allocation', $bank['3:0']['recommendation']['kind']);

    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_closed_invoice_draw_clears_only_a_fully_funded_down_payment_issue(bool $fullAllocation): void
    {
        $objects = $this->apObjects();
        $objects['VendorPayments'][0] = array_replace($objects['VendorPayments'][0], [
            'DocNum' => 201, 'DocType' => 'rSupplier', 'TransferAccount' => 'BANK_GL',
            'TransferSum' => '300000', 'CashSum' => '0', 'PaymentAccounts' => [],
        ]);
        $objects['VendorPayments'][0]['PaymentInvoices'][0]['DocEntry'] = 400;
        $objects['VendorPayments'][0]['PaymentInvoices'][0]['InvoiceType'] = 'it_PurchaseDownPayment';
        $objects['VendorPayments'][0]['PaymentInvoices'][0]['SumApplied'] = $fullAllocation ? '300000' : '250000';
        $objects['JournalEntries'][2] += ['UseAutoStorno' => 'tNO', 'StornoDate' => null];
        $objects['JournalEntries'][] = [
            'JdtNum' => 400, 'Original' => 400, 'OriginalJournal' => 'ttPurchaseDownPayment',
            'ReferenceDate' => '2026-10-31', 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '0', 'Credit' => '300000'],
                ['Line_ID' => 1, 'AccountCode' => 'DP_GL', 'ShortName' => 'DP_GL', 'Debit' => '300000', 'Credit' => '0'],
            ],
        ];
        $invoice = $objects['PurchaseInvoices'][0];
        $objects['PurchaseDownPayments'] = [array_replace($invoice, [
            'DocEntry' => 400, 'DocNum' => 401, 'TransNum' => 400, 'PaidToDate' => '300000', 'DownPaymentType' => 'dptInvoice',
        ])];
        $objects['PurchaseInvoices'][0] = array_replace($invoice, [
            'DocNum' => 101, 'DocDate' => '2026-11-03', 'DocTotal' => '0', 'PaidToDate' => '0', 'DownPaymentAmount' => '300000',
            'DownPaymentsToDraw' => [['DocEntry' => 400, 'AmountToDraw' => '300000', 'GrossAmountToDraw' => '300000']],
        ]);
        $objects['JournalEntries'][3]['ReferenceDate'] = '2026-11-03';
        $objects['JournalEntries'][3] += ['UseAutoStorno' => 'tNO', 'StornoDate' => null];
        $objects['JournalEntries'][3]['JournalEntryLines'][0]['Credit'] = '0';
        $objects['JournalEntries'][3]['JournalEntryLines'][1]['ShortName'] = 'EXPENSE';
        $objects['JournalEntries'][3]['JournalEntryLines'][] = ['Line_ID' => 2, 'AccountCode' => 'DP_GL', 'ShortName' => 'DP_GL', 'Debit' => '0', 'Credit' => '300000'];
        $this->sap = $this->snapshot($objects, '2026-10-20', '2026-11-03');
        $run = $this->analyzeModule(ApAnalysis::class, '2026-11-03');
        $invoiceResult = \App\Models\ApDocumentResult::where('ap_analysis_run_id', $run->id)
            ->where('family', 'PurchaseInvoices')->where('source_key', '100')->sole();
        $this->assertSame('MATCHED', $invoiceResult->matching_status, implode(', ', $invoiceResult->payload['reasons']));
        $this->assertSame('CLOSED', $invoiceResult->sap_status);

        if ($fullAllocation) {
            $issue = array_column($this->issues()['sap'], null, 'line')['3:0'];
            $this->assertSame('MATCHED', $issue['document_state']);
            $this->assertSame($this->tx[1]->id, $issue['bank_candidates'][0]['id']);
            $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
            $this->get($this->issuesUrl())->assertOk()->assertDontSee('Invoice AP #101');
        }
        $this->autoMatch();
        $bankIssues = array_column($this->issues()['bank'], null, 'line');
        if ($fullAllocation) {
            $this->assertArrayNotHasKey('3:0', $bankIssues);
        } else {
            $issue = $bankIssues['3:0'];
            $this->assertNotSame('MATCHED', $issue['document_state']);
            $this->assertSame($this->tx[1]->id, $issue['bank_transactions'][0]['id']);
        }
        $dp = $issue['sap_detail']['references'][0];
        $this->assertSame('300000.0000', $dp['paid_at_snapshot']);
        $this->assertSame('Invoice AP #101', $dp['draws'][0]['label']);
        $this->assertTrue($dp['draws'][0]['matched']);
        $this->assertSame('100', $dp['draws'][0]['journal']);
        $this->assertCount(2, $issue['sap_detail']['journal_lines']);
        $this->assertArrayNotHasKey('3:0', array_column($this->issues()['sap'], null, 'line'));
        $earlier = app(BankDocumentIssues::class)->read($this->maker, $this->account, $this->sap, '2026-11-01', '2026-11-02');
        $earlierIssue = array_column($earlier['bank'], null, 'line')['3:0'];
        $this->assertSame([], $earlierIssue['sap_detail']['references'][0]['draws']);
        $this->assertNotSame('MATCHED', $earlierIssue['document_state']);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get($this->issuesUrl())->assertOk()->assertDontSee('Invoice AP #101');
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

    private function analyzeModule(string $class, string $cutoff): \App\Models\ArAnalysisRun|\App\Models\ApAnalysisRun
    {
        $analysis = app($class);
        $run = $analysis->request($this->maker, [
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => $cutoff, 'currency' => 'IDR', 'request_key' => (string) Str::uuid(),
        ], false);
        $analysis->execute($run->id);
        $run->refresh();
        $this->assertSame('completed', $run->status, $run->reason_code ?? '');
        return $run;
    }

    private function issues(): array
    {
        return app(BankDocumentIssues::class)->read($this->maker, $this->account, $this->sap, '2026-11-01', '2026-11-03');
    }
}
