<?php
/** CLI-only isolated synthetic contract fixture. No runtime scanner/SAP bypass installed. */
if(PHP_SAPI!=='cli'||!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing')throw new RuntimeException('Dedicated Testing CLI only');
return new class {
    use \Tests\Support\ReconciliationFixture,\Tests\Support\ArFixture,\Tests\Support\ApFixture,\Tests\Support\HoldingFixture,\Tests\Support\WorkingCapitalFixture;
    protected function mock(string $class){$m=\Mockery::mock($class);app()->instance($class,$m);return $m;}
    protected function assertSame($expected,$actual,$detail=''):void {if($expected!==$actual)throw new RuntimeException('QA_CONTRACT_FAILED');}
    public function seed(string $password,string $module='bank'):array {
        $this->financeFixture(true);if($module==='ar')$this->sap=$this->snapshot($this->arObjects());elseif($module==='ap')$this->sap=$this->snapshot($this->apObjects());elseif($module!=='bank')throw new RuntimeException('QA_MODULE_NOT_AUTHORIZED');$actors=[];foreach(['admin','maker','reviewer','approver'] as $role){$u=$this->{$role};$u->update(['name'=>$role==='admin'?'UI Reviewer':'QA '.ucfirst($role),'password'=>$password]);$actors[$role]=['id'=>$u->id,'email'=>$u->email];}
        app(\App\Services\AuditTrailService::class)->append('qa','qa.finance_contract','company',$this->company->id,$this->admin->id,$this->company->id,after:['reason_code'=>'SYNTHETIC_SAP_SCANNER_ONLY','entity_ids'=>[$this->sap->id,$this->statement->id],'counts'=>['actors'=>4,'transactions'=>2]]);
        return ['actors'=>$actors,'company_id'=>$this->company->id,'source_id'=>$this->source->id,'account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'statement_snapshot_id'=>\App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$this->statement->id)->value('id'),'transactions'=>array_map(fn($t)=>['id'=>$t->id,'date'=>$t->transaction_date],$this->tx)];
    }
    public function partialArSnapshot(array $ids):string {
        return $this->partialDocumentSnapshot($ids,'ar');
    }
    public function partialApSnapshot(array $ids):string {
        return $this->partialDocumentSnapshot($ids,'ap');
    }
    private function partialDocumentSnapshot(array $ids,string $module):string {
        $this->company=\App\Models\Company::findOrFail($ids['company_id']);if(!str_starts_with($this->company->company_code,'QAF_')||!$this->company->is_active)throw new RuntimeException('QA_SCOPE_REQUIRED');
        $this->source=\App\Models\SapDataSource::where('company_id',$this->company->id)->findOrFail($ids['source_id']);$this->admin=\App\Models\User::findOrFail($ids['admin_id']);$this->reviewer=\App\Models\User::findOrFail($ids['reviewer_id']);config(['sap.local_currencies.'.$this->source->id=>'IDR']);
        $e=app(\App\Services\Reconciliation\SnapshotEvidence::class)->read($ids['snapshot_id'],app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->documentEngine($module)->requiredObjects(),'2026-11-02');$this->objects=$e['objects'];config(['sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);return $this->snapshot($module==='ar'?$this->unresolvedAr($this->objects):$this->unresolvedAp($this->objects))->id;
    }
    public function seedHolding(string $password):array {
        $this->financeFixture(true);$this->holdingFixture();$actors=[];
        foreach(['admin','maker','reviewer','approver'] as $role){$u=$this->{$role};$u->update(['name'=>$role==='admin'?'UI Reviewer':'QA '.ucfirst($role),'password'=>$password]);$actors[$role]=['id'=>$u->id,'email'=>$u->email];}
        app(\App\Services\AuditTrailService::class)->append('qa','qa.holding_contract','company',$this->company->id,$this->admin->id,$this->company->id,after:['reason_code'=>'SYNTHETIC_TWO_SOURCE_ONLY','entity_ids'=>[$this->apReview->id,$this->tx[1]->id],'counts'=>['actors'=>4,'companies'=>2]]);
        return ['actors'=>$actors,'company_id'=>$this->company->id,'company_ids'=>[$this->holdingCompany->id,$this->company->id],'holding_company_id'=>$this->holdingCompany->id,'source_id'=>$this->source->id,'holding_source_id'=>$this->holdingSource->id,'account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'ap_snapshot_id'=>$this->apReview->id,'bank_transaction_id'=>$this->tx[1]->id,'invoice_key'=>'100','application_key'=>'ir:4:400:0','amount'=>'300000','ap_row_before_hash'=>hash('sha256',json_encode(\App\Models\ApSettlement::where('reconciliation_snapshot_id',$this->apReview->id)->sole()->getRawOriginal(),JSON_THROW_ON_ERROR))];
    }


    public function seedCash(string $password): array {
        $this->cashFixture(true);$peer=$this->cashPeer();
        $this->cashApprove(app(\App\Services\WorkingCapital\CashWorkflowService::class)->create($this->maker,'budget',$this->cashInput(['bank_account_id'=>$peer->id,'minimum_cash'=>'1400000'])));
        $actors=[];foreach(['admin','maker','reviewer','approver'] as $role){$u=$this->{$role};$u->update(['name'=>$role==='admin'?'UI Reviewer':'QA '.ucfirst($role),'password'=>$password]);$actors[$role]=['id'=>$u->id,'email'=>$u->email];}
        app(\App\Services\AuditTrailService::class)->append('qa','qa.cash_contract','company',$this->company->id,$this->admin->id,$this->company->id,after:['reason_code'=>'SYNTHETIC_LOCAL_WC_ONLY','entity_ids'=>[$this->cashArReview->id,$this->cashApReview->id],'counts'=>['companies'=>2,'actors'=>4]]);
        return ['actors'=>$actors,'company_id'=>$this->company->id,'company_ids'=>[$this->company->id,$peer->company_id],'source_id'=>$this->source->id,'peer_source_id'=>$peer->sap_data_source_id,'account_id'=>$this->account->id,'peer_account_id'=>$peer->id,'ar_review_id'=>$this->cashArReview->id,'ap_review_id'=>$this->cashApReview->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>$this->cashCutoff,'week_start'=>\Carbon\CarbonImmutable::parse($this->cashCutoff)->addDay()->toDateString(),'as_of'=>now('Asia/Jakarta')->toDateString()];
    }
};
