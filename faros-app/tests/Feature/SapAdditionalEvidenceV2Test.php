<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Services\EvidencePayloadStore;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPolicy;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SapAdditionalEvidenceV2Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_additional_sources_are_read_only_and_nested_or_write_paths_stay_forbidden(): void
    {
        $policy=app(SapPolicy::class);
        foreach(['DownPayments','PurchaseDownPayments','Deposits'] as $object){
            $policy->request('GET',$object);
            foreach([['POST',$object],['PATCH',$object],['DELETE',$object],['GET',$object.'/Login'],['GET',$object.'(1)']] as [$method,$path]){
                try{$policy->request($method,$path);$this->fail('Business write or nested path accepted');}
                catch(DomainException $e){$this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN',$e->getMessage());}
            }
        }
    }

    public function test_additional_snapshot_is_source_bound_immutable_and_does_not_certify_settlement(): void
    {
        $this->financeFixture();
        $objects=$this->objects+['DownPayments'=>[['DocEntry'=>701,'DocDate'=>'2026-11-01','DocCurrency'=>'IDR','DocTotal'=>'100.0000','Cancelled'=>'tNO']], 'PurchaseDownPayments'=>[['DocEntry'=>702,'DocDate'=>'2026-11-01','DocCurrency'=>'IDR','DocTotal'=>'200.0000','Cancelled'=>'tNO']], 'Deposits'=>[['AbsEntry'=>703,'DepositDate'=>'2026-11-01','DepositType'=>'dtChecks','CheckLines'=>[['CheckKey'=>55]]]]];
        $snapshot=$this->snapshot($objects);
        $e=app(SnapshotEvidence::class)->readFinancial($snapshot->id,['DownPayments','PurchaseDownPayments','Deposits'],'2026-11-02');
        $this->assertSame(703,$e['objects']['Deposits'][0]['AbsEntry']);
        $this->assertSame('2026-11-01',$e['objects']['Deposits'][0]['DepositDate']);
        $this->assertSame(55,$e['objects']['Deposits'][0]['CheckLines'][0]['CheckKey']);
        $rows=SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->whereIn('object_type',['DownPayments','PurchaseDownPayments','Deposits'])->get();
        $this->assertCount(3,$rows);
        foreach($rows as $row){$this->assertSame($this->source->id,$row->sap_data_source_id);$this->assertSame('Testing',$row->environment);$this->assertSame($this->company->id,$row->company_id);}
        if (app(EvidencePayloadStore::class)->schemaReady()) {
            $second = $this->snapshot($objects);
            $copies = SapSnapshotRow::where('sap_snapshot_id', $second->id)
                ->whereIn('object_type', ['DownPayments', 'PurchaseDownPayments', 'Deposits'])->get()->keyBy('object_type');
            $this->assertSame($snapshot->content_hash, $second->content_hash);
            foreach ($rows as $row) {
                $this->assertStringStartsWith(EvidencePayloadStore::PREFIX, $row->getRawOriginal('payload'));
                $this->assertSame($row->getRawOriginal('payload'), $copies[$row->object_type]->getRawOriginal('payload'));
                $this->assertSame($row->payload, $copies[$row->object_type]->payload);
            }
        }
        $this->assertTrue(app(\App\Services\Reconciliation\DocumentExposure::class)->hasDrawnAdvance(['DocTotal'=>'0','DownPaymentsToDraw'=>[['DocEntry'=>702,'GrossAmountToDraw'=>'200']]]));
        $this->assertSame(0,\App\Models\BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        Http::assertSent(fn($request)=>str_contains($request->url(),'Deposits')&&$request->method()==='GET');
        $allowedPosts = ['login', 'logout', strtolower(SapPolicy::LOCAL_CURRENCY_ACTION)];
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET'
            && ($request->method() !== 'POST' || !in_array(strtolower(basename(parse_url($request->url(), PHP_URL_PATH))), $allowedPosts, true)));
    }

    public function test_oversized_page_is_read_again_at_the_same_cursor_with_a_smaller_size(): void
    {
        $this->financeFixture();
        config(['sap.page_size' => 20]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $calls = [];
        Http::fake(function ($request) use (&$calls) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $calls[] = [$request->header('Prefer')[0], $query['$skip'] ?? null];
            if (count($calls) === 1) {
                throw new DomainException('SAP_RESPONSE_LIMIT');
            }
            if (count($calls) === 2) {
                return Http::response([
                    'value' => [['DocEntry' => 701, 'DocDate' => '2026-11-01']],
                    '@odata.nextLink' => 'PurchaseDownPayments?%24skip=1',
                ]);
            }

            return Http::response(['value' => [['DocEntry' => 702, 'DocDate' => '2026-11-01']]]);
        });
        $pages = app(SapClient::class)->apSelection($this->source, 'PurchaseDownPayments', '2026-11-02', 'identity', [701, 702]);

        $this->assertSame([701, 702], array_column(array_merge(...iterator_to_array($pages)), 'DocEntry'));
        $this->assertSame([['odata.maxpagesize=20', null], ['odata.maxpagesize=10', null], ['odata.maxpagesize=10', '1']], $calls);
    }

    public function test_deposit_uses_its_verified_date_and_rejects_out_of_window_rows(): void
    {
        $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['*Deposits*'=>Http::response(['value'=>[['AbsEntry'=>7,'DepositDate'=>'2026-10-01']]])]);
        $this->expectExceptionMessage('SAP_RECORD_OUTSIDE_WINDOW');
        iterator_to_array(app(SapClient::class)->pages($this->source,'Deposits','2026-11-01','2026-11-02',fn()=>null));
    }
}
