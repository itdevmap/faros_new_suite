<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Reconciliation\{BankBalanceOverview, BankWorkspaceProjection};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankBalanceOverviewTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\ParallelTesting::resolveTokenUsing(fn () => 'balances-'.getmypid());
        $this->financeFixture();
    }

    private function read(string $date = '2026-11-02'): array
    {
        return app(BankBalanceOverview::class)->read($this->maker, $this->sap->id, '2026-11-02', $date);
    }

    public function test_opening_preparation_progress_does_not_certify_a_balance(): void
    {
        $objects=$this->objects;$objects['JournalEntries']=array_slice($objects['JournalEntries'],1);
        $this->sap=$this->snapshot($objects,'2026-11-01');
        $service=app(\App\Services\Reconciliation\BankGlOpeningEvidence::class);
        $put=new \ReflectionMethod($service,'put');
        $put->invoke($service,$this->sap->id,['status'=>'running','progress'=>37]);
        $row=$this->read()['groups'][0]['rows'][0];
        $this->assertNull($row['gl_balance']);$this->assertTrue($row['pending']);
        $this->assertStringContainsString('37%',$row['gl_status']);
        $put->invoke($service,$this->sap->id,['status'=>'failed','progress'=>0]);
        $row=$this->read()['groups'][0]['rows'][0];
        $this->assertNull($row['gl_balance']);$this->assertFalse($row['pending']);
        $this->assertStringContainsString('belum berhasil',$row['gl_status']);
    }

    private function extra(array $attributes = []): BankAccount
    {
        return BankAccount::create(array_replace($this->account->getAttributes(), ['id' => null,
            'account_number' => 'QA00005678', 'account_hash' => hash('sha256', random_bytes(16)),
            'last_four' => '5678', 'gl_account' => 'OTHER_BANK_GL'], $attributes));
    }

    public function test_explicit_statement_identity_is_shared_with_detail_instead_of_latest_same_date(): void
    {
        $original = \App\Models\ApprovedStatementSnapshot::where('bank_statement_id', $this->statement->id)->sole();
        // A second genuine fixture document with the same canonical transactions,
        // through the normal scan/parse/three-actor approval path (no unique bypass).
        $path = storage_path('app/private/runtime/qa-same-period-'.\Illuminate\Support\Str::uuid().'.csv');
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'))."\n\n");
        try {
            $intake = app(\App\Services\Intake\StatementIntake::class);
            $import = $intake->upload($this->maker, $this->account->id, $path, 'synthetic-second.csv');
            $intake->scan($import->id);
            $parser = app(\App\Services\Parsing\StatementParsing::class);
            $run = $parser->request($this->maker, $import->id, ['request_key'=>(string)\Illuminate\Support\Str::uuid()]);
            $parser->execute($run->id);
            $statement = \App\Models\BankStatement::where('statement_parse_run_id', $run->id)->sole();
            $workflow = app(\App\Services\Parsing\StatementWorkflow::class);
            foreach ([[$this->maker,'submit'],[$this->reviewer,'review'],[$this->approver,'approve']] as [$actor,$action]) {
                $workflow->$action($actor,$statement->id,$statement->version); $statement->refresh();
            }
            $other = \App\Models\ApprovedStatementSnapshot::where('bank_statement_id', $statement->id)->sole();
        } finally { unlink($path); }
        $default = $this->read()['groups'][0]['rows'][0];
        $this->assertSame($other->id, $default['statement_id']);
        $explicit = app(BankBalanceOverview::class)->read($this->maker, $this->sap->id, '2026-11-02', '2026-11-02', $original->id);
        $this->assertSame($original->id, $explicit['groups'][0]['rows'][0]['statement_id']);
        $response = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Testing','account_id'=>$this->account->id,
            'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','statement_snapshot_id'=>$original->id,
        ]));
        $response->assertOk()->assertViewHas('bankGlAnalysis', fn ($v) => $v['statement_id'] === $original->id);
    }

    public function test_explicit_overview_statement_outside_date_or_scope_never_falls_back(): void
    {
        $id = \App\Models\ApprovedStatementSnapshot::where('bank_statement_id', $this->statement->id)->value('id');
        foreach (['2026-11-01', '2026-11-02'] as $date) {
            try {
                app(BankBalanceOverview::class)->read($this->maker, $this->sap->id, '2026-11-02', $date,
                    $date === '2026-11-01' ? $id : (string) \Illuminate\Support\Str::uuid());
                $this->fail('Invalid statement identity accepted');
            } catch (\DomainException $e) { $this->assertSame('BANK_COMPARISON_WINDOW', $e->getMessage()); }
        }
    }

    public function test_native_page_combines_account_summary_without_company_reads_or_finance_writes(): void
    {
        $before = [];
        foreach (['bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots', 'jobs'] as $table) {
            $before[$table] = DB::table($table)->count();
        }
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        $this->mock(BankBalanceOverview::class)->shouldNotReceive('read');
        $response = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'mode' => 'operational', 'tab' => 'Bank-to-GL', 'environment' => 'Testing',
            'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
        ]));
        $response->assertOk()->assertSee('BANK_GL')
            ->assertViewHas('comparison', fn ($v) => $v['bank_closing'] === '900000.0000'
                && $v['gl_closing'] === '900000.0000' && $v['closing_difference'] === '0.0000')
            ->assertSeeInOrder(['data-gl-metric=', 'data-gl-opening-bridge', 'data-gl-allocation=', 'data-gl-row-pairs'], false)
            ->assertDontSee('data-bank-balance-overview', false)->assertDontSee('Riwayat Kasus & Snapshot');
        $page = \Dom\HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame(2, $page->querySelectorAll('.bank-gl-summary [data-gl-allocation]')->length);
        $this->assertNotNull($page->querySelector('dialog#bank-transfer:not([open])'));
        foreach ($before as $table => $count) { $this->assertSame($count, DB::table($table)->count(), $table); }
        Http::assertNothingSent();
    }

    public function test_all_source_accounts_included_with_partial_bank_total_and_independent_proven_gl(): void
    {
        $other = $this->extra();
        $this->mock(BankWorkspaceProjection::class)->shouldReceive('read')->twice()->andReturnUsing(
            fn ($actor, $id, $snapshot, $cutoff, $dailyOnly, $deferBuild) => ['lines' => [
                ['date' => '2026-11-01', 'signed' => $id === $other->id ? '500000.0000' : '900000.0000'],
                ['date' => '2026-11-03', 'signed' => '999999.0000'],
            ]]
        );
        $g = $this->read()['groups'][0];
        $this->assertSame(2, $g['account_count']); $this->assertSame(1, $g['bank_known']);
        $this->assertNull($g['bank_total']); $this->assertSame('900000.0000', $g['bank_subtotal']);
        $this->assertSame('1400000.0000', $g['gl_total']); $this->assertNull($g['difference']);
        $this->assertSame('0.0000', $g['paired_difference']); $this->assertSame(1, $g['paired_count']);
        $this->assertNull($g['rows'][1]['bank_balance']);
    }

    public function test_partial_history_never_builds_or_invents_gl_and_dates_and_currencies_are_separate(): void
    {
        $partial = $this->objects; $partial['JournalEntries'] = array_slice($partial['JournalEntries'], 1);
        $this->sap = $this->snapshot($partial, '2026-11-01');
        $this->extra(['currency_code' => 'USD']);
        $this->extra(['is_active' => false]);
        $this->extra(['sap_data_source_id' => null]);
        $this->mock(BankWorkspaceProjection::class)->shouldNotReceive('read');
        $r = $this->read();
        $this->assertSame(['IDR', 'USD'], array_column($r['groups'], 'currency'));
        $this->assertSame(2, array_sum(array_column($r['groups'], 'account_count')));
        foreach ($r['groups'] as $g) { $this->assertNull($g['gl_total']); $this->assertNull($g['difference']); }
        $this->assertSame('900000.0000', $r['groups'][0]['bank_total']);
        $earlier = $this->read('2026-11-01');
        $this->assertNull($earlier['groups'][0]['bank_total']);
        $this->assertNull($earlier['groups'][0]['bank_subtotal']);
    }

    public function test_shared_coa_is_counted_once_and_pending_projection_is_unknown(): void
    {
        $this->extra(['gl_account' => 'BANK_GL']);
        $this->mock(BankWorkspaceProjection::class)->shouldReceive('read')->once()->andReturn(['lines' => [['date' => '2026-11-02', 'signed' => '-10.5000']]]);
        $g = $this->read()['groups'][0];
        $this->assertSame(1, $g['coa_count']); $this->assertSame('-10.5000', $g['gl_total']);
        $this->assertNull($g['paired_difference']); $this->assertSame(0,$g['paired_count']);
        foreach ($g['rows'] as $row) { $this->assertTrue($row['shared_coa']); $this->assertNull($row['difference']); }
        $this->mock(BankWorkspaceProjection::class)->shouldReceive('read')->once()->andThrow(new \DomainException('BANK_PROJECTION_PENDING'));
        $g = $this->read()['groups'][0];
        $this->assertNull($g['gl_total']); $this->assertNull($g['gl_subtotal']);
        $this->assertStringContainsString('worker', $g['rows'][0]['gl_status']);
    }

    public function test_permission_cutoff_and_stale_source_fail_closed(): void
    {
        try {
            app(BankBalanceOverview::class)->read($this->admin, $this->sap->id, '2026-11-02', '2026-11-02');
            $this->fail('Missing finance permission accepted');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) { $this->assertTrue(true); }
        foreach (['2026-11-03', '2026-10-30'] as $date) {
            try { $this->read($date); $this->fail('Invalid date accepted'); }
            catch (\DomainException $e) { $this->assertSame('BANK_COMPARISON_WINDOW', $e->getMessage()); }
        }
        DB::table('sap_data_sources')->where('id', $this->source->id)->increment('version');
        $this->expectExceptionMessage('RECON_SOURCE_OR_CUTOFF'); $this->read();
    }
}
