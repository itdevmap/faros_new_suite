<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Reconciliation\BankCommandCenter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DashboardBankMonitoringTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;
    protected function setUp():void { parent::setUp();$this->financeFixture();config(['v2.command_center'=>true]); }
    private function read(array $input=[]):array { return app(BankCommandCenter::class)->data($this->maker,$input+['source_id'=>$this->source->id]); }

    public function test_actual_receipts_and_transactions_survive_absent_calendar_without_inventing_obligations():void
    {
        $data=$this->read();$m=$data['metrics'];
        $this->assertSame(1,$m['received_documents']);$this->assertSame(0,$m['accounts_without_documents']);
        $this->assertSame(2,$m['total_transactions']);$this->assertSame(1,$m['unconfigured_accounts']);
        $this->assertNull($m['missing_statements']);$this->assertNull($m['expected_statements']);
        $this->assertSame(0,$m['receipt_errors']);$this->assertSame(1,$data['receipts'][$this->account->id]);
        $this->actingAs($this->maker)->get('/dashboard?mode=operational&period_start=2026-11-01&period_end=2026-11-02')->assertOk()->assertSee('Periode monitoring bank')->assertSee('Dokumen tervalidasi yang mencakup periode')->assertSee('Jadwal belum diatur')->assertDontSee('<strong>?</strong>',false);
    }
    public function test_explicit_empty_period_never_reuses_older_transactions_and_offers_available_period():void
    {
        $m=$this->read(['period_start'=>'2026-10-01','period_end'=>'2026-10-30'])['metrics'];
        $this->assertSame(0,$m['received_documents']);$this->assertSame(1,$m['accounts_without_documents']);$this->assertSame(0,$m['total_transactions']);$this->assertSame(0,$m['auto_matched']);
        $this->actingAs($this->maker)->get('/dashboard?mode=operational&period_start=2026-10-01&period_end=2026-10-30')->assertOk()->assertSee('Lihat periode statement tersedia')->assertViewHas('end','2026-10-30');
    }

    public function test_scoped_monitoring_defaults_to_the_sap_snapshot_window_without_a_statement(): void
    {
        $this->account->update(['is_active' => false]);

        $data = $this->read();
        $this->assertSame($this->sap->period_start, $data['start']);
        $this->assertSame($this->sap->period_end, $data['end']);
        $this->assertSame([$this->sap->id], $data['snapshots']->modelKeys());

        $data = $this->read(['period_start' => '2026-10-01', 'period_end' => '2026-10-30']);
        $this->assertSame('2026-10-30', $data['end']);
        $this->assertTrue($data['snapshots']->isEmpty());
    }
    public function test_second_account_without_statement_does_not_hide_first_accounts_received_document():void
    {
        $other=$this->account->replicate();$other->last_four='9876';$other->account_hash=hash('sha256','second-account');$other->save();
        $m=$this->read()['metrics'];$this->assertSame(2,$m['active_accounts']);$this->assertSame(1,$m['received_documents']);$this->assertSame(1,$m['accounts_without_documents']);$this->assertSame(2,$m['total_transactions']);$this->assertNull($m['missing_statements']);
    }
    public function test_foreign_source_environment_and_revoked_company_access_exclude_receipts_and_transactions():void
    {
        foreach([['source_id'=>999999999],['environment'=>'Production']] as $input){$m=$this->read($input)['metrics'];$this->assertSame(0,$m['active_accounts']);$this->assertSame(0,$m['received_documents']);$this->assertSame(0,$m['total_transactions']);}
        DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);$this->read();
    }
    public function test_invalid_source_proof_is_excluded_from_received_count_without_financial_mutation():void
    {
        $this->mock(\App\Services\Parsing\StatementEvidence::class)->shouldReceive('check')->andThrow(new \DomainException('STATEMENT_PARSE_TAMPERED'));
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $before=DB::table('bank_transactions')->count();$m=$this->read()['metrics'];
        $this->assertSame(0,$m['received_documents']);$this->assertSame(1,$m['receipt_errors']);$this->assertSame(1,$m['accounts_without_documents']);$this->assertSame($before,DB::table('bank_transactions')->count());Http::assertNothingSent();
    }
}
