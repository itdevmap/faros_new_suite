<?php

namespace Tests\Feature;

use App\Models\SapDataSource;
use App\Services\Sap\SapClient;
use DomainException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SapAdaptivePaginationTest extends TestCase
{
    private SapDataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        config(['sap.page_size'=>100, 'sap.max_pages'=>10, 'sap.max_records'=>1000,
            'sap.production_enabled'=>true, 'sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);
        $this->source=new SapDataSource(['company_id'=>321, 'environment'=>'Production', 'company_db'=>'SYNTHETIC',
            'base_url'=>'https://erp.example.invalid:50000/b1s/v2', 'credentials'=>['verify_tls'=>true]]);
    }

    private function collect(): array
    {
        return app(SapClient::class)->rows($this->source,'Invoices','2025-01-01','2025-12-31',fn()=>null);
    }

    public function test_oversized_middle_page_retries_identical_query_then_keeps_smaller_size_without_skips(): void
    {
        $calls=[];$progress=[];
        Http::fake(function($request)use(&$calls){
            parse_str(parse_url($request->url(),PHP_URL_QUERY),$query);
            $size=$request->header('Prefer')[0];$calls[]=[$size,$query];
            if(count($calls)===2)throw new DomainException('SAP_MEMORY_BUDGET');
            $offset=(int)($query['$skip']??0);
            return Http::response(['value'=>[['DocEntry'=>$offset+1,'DocDate'=>'2025-06-01','DocTotal'=>'9999999999999999.1234']]]+
                ($offset<2?['@odata.nextLink'=>'Invoices?$skip='.($offset+1)]:[]));
        });
        $rows=[];
        foreach(app(SapClient::class)->pages($this->source,'Invoices','2025-01-01','2025-12-31',function($n)use(&$progress){$progress[]=$n;})as$page)array_push($rows,...$page);
        $this->assertSame([1,2,3],array_column($rows,'DocEntry'));
        $this->assertSame([1,2,3],$progress);
        $this->assertSame(['odata.maxpagesize=100','odata.maxpagesize=100','odata.maxpagesize=50','odata.maxpagesize=50'],array_column($calls,0));
        $this->assertSame($calls[1][1],$calls[2][1]);
        foreach($calls as[, $query]){
            $this->assertSame("DocDate ge '2025-01-01' and DocDate le '2025-12-31'",$query['$filter']);
            $this->assertSame('DocEntry asc',$query['$orderby']);
        }
        $this->assertSame('9999999999999999.1234',$rows[2]['DocTotal']);
    }

    public function test_server_ignoring_smaller_pages_stops_at_one_with_original_guard(): void
    {
        $sizes=[];
        Http::fake(function($request)use(&$sizes){$sizes[]=$request->header('Prefer')[0];throw new DomainException('SAP_RESPONSE_LIMIT');});
        try{$this->collect();$this->fail('Oversized single document accepted');}
        catch(DomainException $e){$this->assertSame('SAP_RESPONSE_LIMIT',$e->getMessage());}
        $this->assertSame(array_map(fn($n)=>'odata.maxpagesize='.$n,[100,50,25,12,6,3,1]),$sizes);
    }

    public function test_invalid_data_and_http_authorization_errors_are_not_retried_as_page_size_errors(): void
    {
        foreach(['SAP_HTTP_401','SAP_RESPONSE_INVALID','SAP_TLS_CERTIFICATE_UNTRUSTED']as$code){
            $calls=0;Http::swap(new Factory);
            Http::fake(function()use(&$calls,$code){$calls++;throw new DomainException($code);});
            try{$this->collect();$this->fail();}catch(DomainException $e){$this->assertSame($code,$e->getMessage());}
            $this->assertSame(1,$calls);
        }
    }

    public function test_adaptive_page_still_rejects_changed_filters_duplicate_keys_and_outside_dates(): void
    {
        foreach(['filter'=>'SAP_PAGINATION_WINDOW_CHANGED','duplicate'=>'SAP_DUPLICATE_OR_INVALID_KEY','date'=>'SAP_RECORD_OUTSIDE_WINDOW']as$kind=>$expected){
            $calls=0;Http::swap(new Factory);
            Http::fake(function()use(&$calls,$kind){
                if(++$calls===1)throw new DomainException('SAP_MEMORY_BUDGET');
                $row=['DocEntry'=>1,'DocDate'=>$kind==='date'?'2024-12-31':'2025-01-01'];
                return Http::response(['value'=>$kind==='duplicate'?[$row,$row]:[$row]]+
                    ($kind==='filter'?['@odata.nextLink'=>"Invoices?\$skip=1&\$filter=DocDate%20ge%20'1900-01-01'"]:[]));
            });
            try{$this->collect();$this->fail();}catch(DomainException $e){$this->assertSame($expected,$e->getMessage());}
        }
    }

    public function test_shared_ar_and_ap_collections_keep_identity_selection_and_adapt(): void
    {
        foreach(['arSelection'=>'Invoices','apSelection'=>'PurchaseInvoices']as$method=>$object){
            $calls=[];Http::swap(new Factory);
            Http::fake(function($r)use(&$calls){
                $calls[]=$r->header('Prefer')[0];
                if(count($calls)===1)throw new DomainException('SAP_RESPONSE_LIMIT');
                return Http::response(['value'=>[['DocEntry'=>7,'DocDate'=>'2025-01-01','DocTotal'=>'0.0001']]]);
            });
            $pages=iterator_to_array(app(SapClient::class)->$method($this->source,$object,'2025-12-31','identity',[7]));
            $this->assertSame(7,$pages[0][0]['DocEntry']);
            $this->assertSame(['odata.maxpagesize=100','odata.maxpagesize=50'],$calls);
            Http::assertSent(fn($r)=>$r->method()==='GET'&&str_contains(urldecode($r->url()),"(DocEntry eq 7) and DocDate le '2025-12-31'"));
        }
    }

    public function test_adaptation_does_not_bypass_record_or_page_limits(): void
    {
        foreach(['sap.max_records'=>'SAP_RECORD_LIMIT','sap.max_pages'=>'SAP_PAGE_LIMIT']as$setting=>$expected){
            config(['sap.max_pages'=>10,'sap.max_records'=>1000,$setting=>1]);
            $calls=0;Http::swap(new Factory);
            Http::fake(function($r)use(&$calls){
                if(++$calls===1)throw new DomainException('SAP_MEMORY_BUDGET');
                parse_str(parse_url($r->url(),PHP_URL_QUERY),$q);$offset=(int)($q['$skip']??0);
                return Http::response(['value'=>[['DocEntry'=>$offset+1,'DocDate'=>'2025-01-01']],'@odata.nextLink'=>'Invoices?$skip='.($offset+1)]);
            });
            try{$this->collect();$this->fail();}catch(DomainException $e){$this->assertSame($expected,$e->getMessage());}
        }
    }

    public function test_real_response_budget_recovers_in_bounded_128m_subprocess_and_preserves_decimals(): void
    {
        $process=new \Symfony\Component\Process\Process([PHP_BINARY,'-d','memory_limit=128M',base_path('../scripts/sap-adaptive-page-probe.php')],base_path());
        $process->setTimeout(60);$process->mustRun();
        $result=json_decode($process->getOutput(),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(105,$result['rows']);
        $this->assertSame([100,50,50,50],$result['requested_sizes']);
        $this->assertSame([50,100,105],$result['progress']);
        $this->assertTrue($result['exact_values']);
        $this->assertLessThan(80*1024*1024,$result['peak_bytes']);
    }
}
