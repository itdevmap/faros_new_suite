<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Reconciliation\BankBalanceOverview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankAccountSuffixDisplayTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;
    protected function setUp():void{parent::setUp();$this->financeFixture();config(['v2.matching'=>true,'v2.matching_workbench'=>true]);Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();}

    public function test_upload_history_matching_and_bank_gl_use_same_mask_without_exposing_full_number(): void
    {
        $before=$this->account->getRawOriginal('account_number');
        foreach([
            '/workspace/statements?mode=operational&environment=Testing&tab=Upload%20Manual',
            '/workspace/statements?mode=operational&environment=Testing&tab=Riwayat',
            '/workspace/bank?'.http_build_query(['mode'=>'operational','environment'=>'Testing','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']),
            '/workspace/bank?'.http_build_query(['mode'=>'operational','environment'=>'Testing','tab'=>'Bank-to-GL','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']),
        ] as $url){$this->actingAs($this->maker)->get($url)->assertOk()->assertSee('001234')->assertDontSee('QA00001234');}
        $this->assertSame($before,$this->account->fresh()->getRawOriginal('account_number'));
        $this->assertSame('1234',$this->account->fresh()->last_four);
        Http::assertNothingSent();
    }

    public function test_overview_and_projected_account_query_share_suffix_and_keep_raw_number_hidden(): void
    {
        $overview=app(BankBalanceOverview::class)->read($this->maker,$this->sap->id,'2026-11-02','2026-11-02');
        $row=$overview['groups'][0]['rows'][0];$this->assertSame('001234',$row['last_six']);$this->assertSame('1234',$row['last_four']);
        $a=BankAccount::whereKey($this->account->id)->firstOrFail(['id','bank_code','last_four','account_number']);
        $queries=0;DB::listen(function()use(&$queries){$queries++;});
        $this->assertSame('001234',$a->last_six);$this->assertSame(0,$queries);
        $this->assertArrayNotHasKey('account_number',$a->toArray());
    }

    public function test_command_center_and_compact_matching_account_queries_load_the_same_suffix(): void
    {
        config(['v2.command_center'=>true]);
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'mode'=>'operational','environment'=>'Testing','tab'=>'Command Center',
            'period_start'=>'2026-11-01','period_end'=>'2026-11-02',
        ]))->assertOk()->assertSee('001234')->assertDontSee('QA00001234');
        config(['v2.matching_workbench'=>false]);
        $this->get('/workspace/bank?'.http_build_query([
            'mode'=>'operational','environment'=>'Testing','tab'=>'Matching','account_id'=>$this->account->id,
            'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02',
        ]))->assertOk()->assertSee('001234')->assertDontSee('QA00001234');
        Http::assertNothingSent();
    }
}
