<?php
if(PHP_SAPI!=='cli'||!app()->environment('testing'))throw new RuntimeException('OWNED_TESTING_ONLY');
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
    use Tests\Support\ReconciliationFixture,Tests\Support\ArFixture,Tests\Support\ApFixture,Tests\Support\WorkingCapitalFixture;
    protected function mock(string $class){$m=Mockery::mock($class);app()->instance($class,$m);return $m;}
    protected function assertSame($a,$b,$detail=''):void{if($a!==$b)throw new RuntimeException('QA_FIXTURE_CONTRACT');}
    public function seed(string $password):array
    {
        config(['queue.default'=>'sync','v2.automatic_approval'=>false]);
        return Illuminate\Support\Facades\DB::transaction(function()use($password){
            $this->financeFixture(true);$cutoff=Carbon\CarbonImmutable::now()->toDateString();$week=Carbon\CarbonImmutable::parse($cutoff)->startOfWeek()->addWeek()->toDateString();$this->cashCutoff=$cutoff;
            $this->cashStatement(str_replace('#Period End: 2026-11-02','#Period End: '.$cutoff,file_get_contents(resource_path('fixtures/parsing/statement-valid.csv'))));
            $this->objects=$this->arObjects();$objects=$this->apObjects();
            foreach(['Invoices','PurchaseInvoices'] as $family){$original=$objects[$family][0];$objects[$family]=[];for($i=0;$i<36;$i++){$doc=$original;$doc['DocEntry']+=(int)$i;$doc['DocNum']='SYNTHETIC-'.($family==='Invoices'?'AR':'AP').'-'.($i+1);$doc['DocumentStatus']='bost_Open';$doc['PaidToDate']='0';unset($doc['UpdateDate']);$objects[$family][]=$doc;}}
            $this->objects=$objects;$this->sap=$this->snapshot($objects,'2026-10-20',$cutoff);
            foreach([App\Services\Reconciliation\ArAnalysis::class,App\Services\Reconciliation\ApAnalysis::class] as $class){$s=app($class);$run=$s->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>$cutoff,'currency'=>'IDR','request_key'=>(string)Illuminate\Support\Str::uuid()],false);$s->execute($run->id);}
            $holding=$this->cashPeer();$deficit=$this->cashPeer();config(['weekly_workspace.holding_company_ids'=>[$holding->company_id]]);
            $planning=app(App\Services\WorkingCapital\WeeklyPlanning::class);$base=null;
            foreach([$this->account,$holding,$deficit] as $a){$expenses=$a->id===$deficit->id?[['category'=>'project','description'=>'Synthetic non AP project','amount'=>'1200000','date'=>$week,'priority'=>'High','non_ap'=>true]]:[];$w=$planning->save($this->maker,'weekly_plan',['bank_account_id'=>$a->id,'cutoff'=>$cutoff,'week_start'=>$week,'minimum_cash'=>'100000','selections'=>[],'expenses'=>$expenses,'confirmed'=>true,'reason'=>'Synthetic browser weekly baseline','request_key'=>(string)Illuminate\Support\Str::uuid()]);$planning->transition($this->maker,$w->id,'submit',1);$planning->transition($this->reviewer,$w->id,'review',2);$planning->transition($this->approver,$w->id,'approve',3);if($a->id===$this->account->id)$base=$w->id;}
            foreach([$this->maker,$this->reviewer,$this->approver] as $u)$u->update(['password'=>$password]);
            return ['admin_id'=>$this->admin->id,'user'=>['id'=>$this->maker->id,'email'=>$this->maker->email],'reviewer'=>['id'=>$this->reviewer->id,'email'=>$this->reviewer->email],'approver'=>['id'=>$this->approver->id,'email'=>$this->approver->email],'actor_ids'=>[$this->admin->id,$this->maker->id,$this->reviewer->id,$this->approver->id],'company_ids'=>[$this->company->id,$holding->company_id,$deficit->company_id],'source_ids'=>[$this->source->id,$holding->sap_data_source_id,$deficit->sap_data_source_id],'account_ids'=>[$this->account->id,$holding->id,$deficit->id],'holding_company_id'=>$holding->company_id,'currencies'=>[$this->source->id=>'IDR',$holding->sap_data_source_id=>'IDR',$deficit->sap_data_source_id=>'IDR'],'cutoff'=>$cutoff,'week'=>$week,'base_id'=>$base];
        });
    }
};
