<?php
namespace Tests\Feature;

use App\Models\{BankAccount,CashSnapshot,CashWorkflow};
use App\Services\WorkingCapital\{AccountLiquidity,CashConsolidation,WeeklyPlanning};
use Carbon\CarbonImmutable as C;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Tests\Support\{ReconciliationFixture,WorkingCapitalFixture};
use Tests\TestCase;

class AccountLiquidityTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture,WorkingCapitalFixture;

    protected function setUp():void
    {
        parent::setUp();C::setTestNow('2026-11-09 12:00:00 Asia/Jakarta');$this->financeFixture();$this->give($this->admin,'finance_staff');app(\App\Services\SecurityAdministration::class)->grantCompany($this->actor('system_admin'),$this->admin->id,$this->company->id,true,false);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
    }
    protected function tearDown():void{C::setTestNow();parent::tearDown();}
    private function designation(string $type='kmk',int $version=1):array{return ['liquidity_type'=>$type,'liquidity_version'=>$version,'reason'=>'Explicit synthetic Finance KMK designation'];}

    public function test_designation_is_audited_versioned_idempotent_and_does_not_rewrite_source_master_version():void
    {
        $s=app(AccountLiquidity::class);$version=$this->account->fresh()->version;$hash=$this->statement->content_hash;
        $a=$s->set($this->admin,$this->account->id,$this->designation());$this->assertSame('kmk',$a->liquidity_type);$this->assertSame(2,(int)$a->liquidity_version);
        $this->assertSame($version,$a->version);$this->assertSame($hash,$this->statement->fresh()->content_hash);
        $event=DB::table('audit_events')->where('action','cash.account_liquidity_changed')->sole();
        $before=json_decode($event->before_data,true);$after=json_decode($event->after_data,true);
        $this->assertSame('operating',$before['label']);$this->assertSame('kmk',$after['label']);$this->assertSame(2,$after['version']);$this->assertSame($this->designation()['reason'],$after['description']);
        $s->set($this->admin,$a->id,$this->designation(version:2));$this->assertSame(1,DB::table('audit_events')->where('action','cash.account_liquidity_changed')->count());
        try{$s->set($this->admin,$a->id,$this->designation('operating'));$this->fail('stale classification changed');}catch(\DomainException $e){$this->assertSame('WEEKLY_LIQUIDITY_VERSION_CHANGED',$e->getMessage());}
        $this->assertTrue(app(\App\Services\AuditTrailService::class)->verify());Http::assertNothingSent();
    }
    public function test_non_admin_and_cross_environment_changes_are_refused_server_side():void
    {
        $this->actingAs($this->maker)->postJson(route('capital.accounts.liquidity',$this->account->id),$this->designation())->assertForbidden();
        foreach([['environment'=>'Production'],['company_id'=>$this->company->id+1000],['source_id'=>$this->source->id+1000]] as $wrong){
            request()->attributes->set('faros.context',array_replace(['mode'=>'operational','environment'=>'Testing','company_id'=>null,'source_id'=>null],$wrong));
            try{app(AccountLiquidity::class)->set($this->admin,$this->account->id,$this->designation());$this->fail('cross namespace mutation');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){$this->assertSame(BankAccount::class,$e->getModel());}
        }
        $this->assertSame('operating',$this->account->fresh()->liquidity_type);Http::assertNothingSent();
    }
    public function test_ringkasan_splits_only_classified_negative_and_preserves_signed_bank_position():void
    {
        // Existing fixture has no KMK: use a separately approved source period, no raw source edits.
        Http::fake(function($r){if(str_ends_with($r->url(),'/Login'))return Http::response(['SessionId'=>'synthetic']);if(str_ends_with($r->url(),'/Logout'))return Http::response('',204);return Http::response(['value'=>$this->bankCoaContract($r)]);});
        $this->cashStatement("#BANK STATEMENT\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-03\n#Period End: 2026-11-08\n#Opening Balance: 900000\n#Closing Balance: -9000000000\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-04,REF03,KMK DRAW,9000900000,0,-9000000000\n");
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $s=app(AccountLiquidity::class);$s->set($this->admin,$this->account->id,$this->designation());
        $a=$this->account->fresh();$service=app(CashConsolidation::class);$data=$service->read($this->maker,['company'=>(string)$a->company_id,'environment'=>'Testing','cutoff'=>'2026-11-08']);
        $this->assertSame('0.0000',$data['totals']['balance']);$this->assertSame('9000000000.0000',$data['totals']['kmk_used']);
        $this->assertSame('-9000000000.0000',$service->bankPosition($this->maker,$a,'2026-11-08')['balance']);
        $url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','company'=>$a->company_id,'environment'=>'Testing','cutoff'=>'2026-11-08','week_start'=>'2026-11-09']);
        $this->actingAs($this->maker)->get($url.'&tab=Budget+Mingguan')->assertOk()->assertSee('Kas Operasional')->assertSee('KMK digunakan')->assertSee('9.000.000.000,00')->assertSee('data-kmk-summary',false);
        $this->get($url.'&tab=Saldo+Cut-off')->assertOk()->assertSee('Fasilitas KMK')->assertDontSee('Simpan klasifikasi');
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$a->id)->count());Http::assertNothingSent();
    }
    public function test_classification_settings_validate_reason_and_optimistic_version():void
    {
        $this->actingAs($this->admin)->postJson(route('capital.accounts.liquidity',$this->account->id),$this->designation()+['environment'=>'Testing'])->assertOk()->assertJsonPath('liquidity_type','kmk');
        $this->postJson(route('capital.accounts.liquidity',$this->account->id),$this->designation('operating'))->assertStatus(409);
        $this->postJson(route('capital.accounts.liquidity',$this->account->id),array_replace($this->designation(),['reason'=>'x']))->assertUnprocessable();
        $this->postJson(route('capital.accounts.liquidity',$this->account->id),$this->designation('unsupported'))->assertUnprocessable();
        Http::assertNothingSent();
    }

    private function planInput(array $changes=[]):array
    {
        return array_replace(['bank_account_id'=>$this->account->id,'cutoff'=>'2026-11-02','week_start'=>'2026-11-09','request_key'=>(string)\Illuminate\Support\Str::uuid(),'reason'=>'Synthetic KMK plan verification','minimum_cash'=>'0','confirmed'=>true,'selections'=>[],'expenses'=>[]],$changes);
    }
    public function test_unverified_extra_credit_use_can_save_draft_but_cannot_submit():void
    {
        app(AccountLiquidity::class)->set($this->admin,$this->account->id,$this->designation());
        $s=app(WeeklyPlanning::class);$w=$s->save($this->maker,'weekly_plan',$this->planInput(['expenses'=>[['category'=>'operational','description'=>'Synthetic cost beyond available cash','amount'=>'1000000','date'=>'2026-11-10','priority'=>'Normal','non_ap'=>true]]]));
        try{$s->transition($this->maker,$w->id,'submit',1);$this->fail('Unverified additional KMK was submitted');}catch(\DomainException $e){$this->assertSame('WEEKLY_KMK_LIMIT_UNVERIFIED',$e->getMessage());}
        $this->assertSame('draft',$w->fresh()->status);$this->assertSame(0,CashSnapshot::where('cash_workflow_id',$w->id)->count());Http::assertNothingSent();
    }
    public function test_classification_does_not_rewrite_or_invalidate_an_approved_plan_snapshot():void
    {
        $s=app(WeeklyPlanning::class);$w=$s->save($this->maker,'weekly_plan',$this->planInput());
        $s->transition($this->maker,$w->id,'submit',1);$s->transition($this->reviewer,$w->id,'review',2);$s->transition($this->approver,$w->id,'approve',3);
        $snapshot=CashSnapshot::where('cash_workflow_id',$w->id)->sole();$before=$snapshot->getRawOriginal();
        app(AccountLiquidity::class)->set($this->admin,$this->account->id,$this->designation());
        $this->assertSame($before,$snapshot->fresh()->getRawOriginal());
        $this->assertSame('900000.0000',$s->forecast($this->maker,$w->fresh())['ending']);
        $this->assertSame('approved',$s->read($this->maker,$w->id)->status);
        $report=app(\App\Services\WorkingCapital\WeeklyScopeReport::class)->rows($this->approver,['company_ids'=>[$this->company->id],'environment'=>'Testing','currency'=>'IDR','week_start'=>$w->week_start,'cutoff'=>$w->cutoff]);
        $rows=collect($report['rows'])->filter(fn($r)=>$r[7]==='liquidity_current');$this->assertCount(6,$rows);
        $this->assertSame('900000.0000',$rows->first(fn($r)=>$r[8]==='ending_cash_balance')[10]);
        Http::assertNothingSent();
    }
    public function test_kmk_cannot_be_used_as_either_holding_transfer_leg_without_policy():void
    {
        $a=$this->account->fresh();$other=$a->replicate();$other->id=$a->id+1;
        $a->liquidity_type='kmk';$other->liquidity_type='operating';
        foreach([[$a,$other],[$other,$a]] as [$source,$target]){
            try{app(WeeklyPlanning::class)->holdingScope($source,$target,['leg'=>'contribution']);$this->fail('Facility became transferable cash');}
            catch(\DomainException $e){$this->assertSame('WEEKLY_KMK_FUNDING_POLICY_REQUIRED',$e->getMessage());}
        }
        Http::assertNothingSent();
    }
    public function test_settings_form_honors_current_global_source_revision_and_rejects_stale_or_wrong_environment():void
    {
        $context=app(\App\Services\GlobalSourceContext::class)->select($this->admin,'sap:'.$this->source->id,$this->company->id);
        $this->actingAs($this->admin)->withSession([\App\Services\GlobalSourceContext::KEY=>$context]);
        $response=$this->get('/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Saldo Cut-off','cutoff'=>'2026-11-02','week_start'=>'2026-11-09']));$response->assertOk();
        $dom=new \DOMDocument;@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $revision=$xpath->query('//form[contains(@action,"/capital/accounts/'.$this->account->id.'/liquidity")]//input[@name="_source_revision"]')->item(0)?->getAttribute('value');
        $this->assertSame($context['revision'],$revision);
        $url=route('capital.accounts.liquidity',$this->account->id);
        $this->postJson($url,$this->designation())->assertStatus(409);
        $this->postJson($url,$this->designation()+['_source_revision'=>$revision,'environment'=>'Production'])->assertStatus(409);
        $this->postJson($url,$this->designation()+['_source_revision'=>$revision,'environment'=>'Testing'])->assertOk();
        $this->postJson($url,$this->designation('operating',2)+['_source_revision'=>'stale'])->assertStatus(409);
        $this->assertSame('kmk',$this->account->fresh()->liquidity_type);Http::assertNothingSent();
    }
}
