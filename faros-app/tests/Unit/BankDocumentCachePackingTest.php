<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankWorkspaceProjection;
use Illuminate\Support\Facades\{Cache, Crypt};
use Tests\TestCase;

class BankDocumentCachePackingTest extends TestCase
{
    private function payload(array $rows): array
    {
        return ['scope'=>'synthetic-packing','verified_at'=>time(),'projection_kind'=>'documents','lines'=>[], 'payments'=>[], 'partners'=>[], 'documents'=>$rows];
    }

    private function stored(array $payload, callable $assert): void
    {
        $reader=app(BankWorkspaceProjection::class);$encode=new \ReflectionMethod($reader,'encodeDocuments');$read=new \ReflectionMethod($reader,'cached');
        $key='faros:bank:packing-test:'.bin2hex(random_bytes(12)).':documents';
        try{$json=$encode->invoke($reader,$payload);Cache::store('file')->put($key,Crypt::encryptString($json),60);$assert($json,$read->invoke($reader,$key,$payload['scope']));}
        finally{Cache::store('file')->forget($key);}
    }

    public function test_large_document_catalog_round_trips_below_existing_eight_mib_cap_without_losing_values(): void
    {
        $rows=[];
        for($i=0;$i<15941;$i++)$rows[]=['id'=>'synthetic-'.$i,'family'=>'IncomingPayments','type'=>'IP','document'=>'IP-'.$i,'source_key'=>(string)$i,
            'partner'=>'SYNTHETIC_CUSTOMER','partner_name'=>str_repeat('Synthetic ',15),'partner_type'=>'customer','partner_label'=>'Synthetic customer',
            'date'=>'2026-11-01','currency'=>'IDR','amount'=>'9712800.0000','gl_key'=>'2:0','signed'=>'9712800.0000','role'=>'parent','parent_id'=>null,'parent_document'=>null,'unavailable'=>null];
        $payload=$this->payload($rows);
        $this->assertGreaterThan(8*1024*1024,strlen(json_encode($payload,JSON_THROW_ON_ERROR)));
        $this->stored($payload,function($json,$restored)use($payload){$this->assertLessThan(8*1024*1024,strlen($json));$this->assertSame($payload,$restored);$this->assertCount(15941,$restored['documents']);});
    }

    public function test_heterogeneous_rows_use_lossless_legacy_representation_and_empty_catalog_is_valid(): void
    {
        foreach([[['id'=>'a','amount'=>null],['id'=>'b','extra'=>'retained','amount'=>'0.0000']],[]] as $rows){
            $payload=$this->payload($rows);$this->stored($payload,fn($json,$restored)=>$this->assertSame($payload,$restored));
        }
    }

    public function test_malformed_column_counts_wrong_scope_and_stale_evidence_are_rejected(): void
    {
        $reader=app(BankWorkspaceProjection::class);$read=new \ReflectionMethod($reader,'cached');$key='faros:bank:packing-test:'.bin2hex(random_bytes(12)).':documents';
        try{
            foreach([
                $this->payload([['id','extra']])+['document_fields'=>['id']],
                $this->payload([['id','value']])+['document_fields'=>['id','id']],
                array_replace($this->payload([]),['scope'=>'different-scope']),
                array_replace($this->payload([]),['verified_at'=>time()-901]),
            ] as $payload){Cache::store('file')->put($key,Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR)),60);$this->assertNull($read->invoke($reader,$key,'synthetic-packing'));}
        }finally{Cache::store('file')->forget($key);}
    }
}
