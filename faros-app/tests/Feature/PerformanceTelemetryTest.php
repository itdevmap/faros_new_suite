<?php

namespace Tests\Feature;

use App\Models\{Role,User};
use App\Services\{OperationalTelemetry,SecurityCatalog};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PerformanceTelemetryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_request_id_timing_and_secret_free_admin_infrastructure_are_available(): void
    {
        app(SecurityCatalog::class)->install();$admin=User::factory()->create();
        DB::table('user_roles')->insert(['user_id'=>$admin->id,'role_id'=>Role::where('code','system_admin')->value('id')]);
        $response=$this->actingAs($admin)->getJson('/sap/worker/status')->assertOk()->assertHeader('X-Request-ID');
        $data=$response->json('monitoring');$this->assertIsArray($data);$this->assertArrayHasKey('failed_jobs',$data);$this->assertArrayHasKey('slow_endpoints',$data);
        foreach(['company_id','account_id','company_db','credentials','password','token','payload'] as $key)$this->assertArrayNotHasKey($key,$data);
        $rows=app(OperationalTelemetry::class)->infrastructure();$this->assertGreaterThanOrEqual(1,$rows['request_samples']);
    }

    public function test_unprivileged_user_cannot_read_infrastructure_status(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/sap/worker/status')->assertForbidden();
    }

    public function test_display_uniqueness_is_source_revision_bound_and_shared_across_actors(): void
    {
        $a=new \App\Jobs\WarmBankWorkspaceProjection(1,10,'snapshot','2026-12-12','frozen-scope-a');
        $b=new \App\Jobs\WarmBankWorkspaceProjection(2,10,'snapshot','2026-12-12','frozen-scope-a');
        $c=new \App\Jobs\WarmBankWorkspaceProjection(2,10,'snapshot','2026-12-12','frozen-scope-b');
        $this->assertSame($a->uniqueId(),$b->uniqueId());$this->assertNotSame($b->uniqueId(),$c->uniqueId());
        $this->assertLessThan(config('queue.connections.database.retry_after'),$a->timeout);
    }

    public function test_completed_requests_are_not_retained_by_fatal_logging_hook(): void
    {
        $middleware=new \App\Http\Middleware\RequestIdentifier;
        $references=[];
        for($i=0;$i<20;$i++){
            $request=\Illuminate\Http\Request::create('/up');$references[]=\WeakReference::create($request);
            $middleware->handle($request,fn()=>new \Symfony\Component\HttpFoundation\Response('ok'));
            unset($request);
        }
        gc_collect_cycles();
        foreach($references as $reference)$this->assertNull($reference->get());
    }
}
