<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\{SnapshotEvidence,ArAnalysis,ApAnalysis};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\{ReconciliationFixture,ApParityFixture};
use Tests\TestCase;

class DocumentScopedEvidenceTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture,ApParityFixture;

    protected function setUp(): void { parent::setUp(); $this->financeFixture(); }

    public function test_ar_and_ap_results_are_equivalent_to_full_projection_with_complete_related_journals(): void
    {
        foreach (['ar'=>ArAnalysis::class,'ap'=>ApAnalysis::class] as $m=>$class) {
            $objects=$m==='ar'?$this->arObjects():$this->apParityObjects();
            $objects['JournalEntries'][]=['JdtNum'=>9999,'ReferenceDate'=>'2026-11-01','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'UNRELATED','ShortName'=>'OTHER','Debit'=>'1','Credit'=>'0']]];
            $s=$this->snapshot($objects);$r=app(SnapshotEvidence::class);
            $full=$r->readFinancial($s->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');$scoped=$r->readDocuments($s->id,$m,'2026-11-02');
            $this->assertSame($m,$scoped['document_projection']['module']);
            $this->assertNotContains(9999,array_column($scoped['objects']['JournalEntries'],'JdtNum'));
            foreach($scoped['objects']['JournalEntries'] as $journal) {
                $original=collect($full['objects']['JournalEntries'])->firstWhere('JdtNum',$journal['JdtNum']);
                $this->assertCount(count($original['JournalEntryLines']),$journal['JournalEntryLines']);
                foreach($journal['JournalEntryLines'] as $n=>$line){
                    $keys=array_flip(['Line_ID','AccountCode','ShortName','Debit','Credit','FCCurrency','FCDebit','FCCredit']);
                    $this->assertSame(array_intersect_key($original['JournalEntryLines'][$n],$keys),array_intersect_key($line,$keys));
                }
            }
            $a=app($class)->calculate($full,'2026-11-02','IDR');$b=app($class)->calculate($scoped,'2026-11-02','IDR');
            $this->assertSame($a['documents'],$b['documents']);$this->assertSame($a['summary'],$b['summary']);$this->assertSame($a['coverage']['gl'],$b['coverage']['gl']);
        }
    }

    public function test_annual_unrelated_journals_do_not_consume_retained_budget(): void
    {
        $o=$this->arObjects();for($i=100;$i<130;$i++){$o['JournalEntries'][]=['JdtNum'=>$i,'ReferenceDate'=>'2026-11-01','JournalEntryLines'=>array_fill(0,200,['Line_ID'=>0,'AccountCode'=>'OTHER','ShortName'=>'OTHER','Debit'=>'1','Credit'=>'0'])];}
        $s=$this->snapshot($o);config(['sap.snapshot_financial_max_bytes'=>30000]);$r=app(SnapshotEvidence::class);
        try{$r->readFinancial($s->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');$this->fail('Full projection must enforce budget');}catch(DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
        $e=$r->readDocuments($s->id,'ar','2026-11-02');$this->assertLessThan(30000,$e['document_projection']['retained_bytes']);
        $this->assertSame([2,10],array_column($e['objects']['JournalEntries'],'JdtNum'));
    }

    public function test_tampered_or_added_unrelated_row_still_rejects_whole_source(): void
    {
        $s=$this->snapshot($this->arObjects());$row=SapSnapshotRow::where('sap_snapshot_id',$s->id)->where('object_type','JournalEntries')->firstOrFail()->replicate();
        $p=$row->payload;$p['JdtNum']=9876;foreach($p['JournalEntryLines'] as &$l){$l['AccountCode']=$l['ShortName']='UNRELATED';}unset($l);
        $row->source_key='EXTRA_UNRELATED';$row->payload=$p;$row->version_hash=app(SnapshotEvidence::class)->hash($p);$row->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');app(SnapshotEvidence::class)->readDocuments($s->id,'ar','2026-11-02');
    }

    public function test_control_adjustment_partner_manual_and_native_payment_journals_keep_all_siblings(): void
    {
        $o=$this->arObjects();$i=$o['Invoices'][0];$extra=[];
        foreach([['AccountCode'=>$i['ControlAccount'],'ShortName'=>'OTHER'],['AccountCode'=>'OTHER','ShortName'=>$i['CardCode']]] as $n=>$line){$extra[]=['JdtNum'=>900+$n,'ReferenceDate'=>'2026-11-01','OriginalJournal'=>'ttJournalEntry','JournalEntryLines'=>[$line+['Line_ID'=>0,'Debit'=>'1','Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'SIBLING','ShortName'=>'SIBLING','Debit'=>'0','Credit'=>'1']]];}
        $extra[]=['JdtNum'=>902,'ReferenceDate'=>'2026-11-01','OriginalJournal'=>'ttReceipt','JournalEntryLines'=>[['AccountCode'=>'UNRELATED']]];
        $o['JournalEntries']=[...$o['JournalEntries'],...$extra];$s=$this->snapshot($o);$e=app(SnapshotEvidence::class)->readDocuments($s->id,'ar','2026-11-02');
        $this->assertSame($extra,array_slice($e['objects']['JournalEntries'],-3));
    }

    public function test_small_budget_unknown_module_cutoff_and_source_version_fail_closed(): void
    {
        $s=$this->snapshot($this->arObjects());$r=app(SnapshotEvidence::class);
        foreach([['bad','2026-11-02','DOCUMENT_EVIDENCE_MODULE'],['ar','2026-12-01','RECON_SOURCE_OR_CUTOFF']] as [$m,$date,$reason]){try{$r->readDocuments($s->id,$m,$date);$this->fail('Invalid context accepted');}catch(DomainException $e){$this->assertSame($reason,$e->getMessage());}}
        config(['sap.snapshot_financial_max_bytes'=>1]);try{$r->readDocuments($s->id,'ar','2026-11-02');$this->fail('Budget accepted');}catch(DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
        \Illuminate\Support\Facades\DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');$this->expectExceptionMessage('RECON_SOURCE_OR_CUTOFF');$r->readDocuments($s->id,'ar','2026-11-02');
    }
}
