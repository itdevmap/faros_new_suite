<?php

namespace Tests\Feature;

use App\Models\{Role,User};
use App\Services\{OperationalTelemetry,SecurityCatalog};
use App\Support\ViewLoadBudget;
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

    public function test_dashboard_reports_the_one_second_view_budget_and_server_timing(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()
            ->assertHeader('X-Faros-View-Budget-Ms', '1000')->assertHeader('Server-Timing');
        $views = app(OperationalTelemetry::class)->recentViewLoads();
        $this->assertContains('dashboard.main', array_column($views, 'view'));
    }

    public function test_ready_and_preparing_samples_are_counted_separately_at_the_one_second_threshold(): void
    {
        $html = new \Illuminate\Http\Response('<main data-dashboard-display-pending></main>');
        $html->headers->set('Content-Type', 'text/html');
        $this->assertSame('preparing', ViewLoadBudget::phase($html));
        $html->setContent('<main data-bank-difference-pending="0"></main>');
        $this->assertSame('ready', ViewLoadBudget::phase($html));

        $stats = app(OperationalTelemetry::class)->viewLoads([
            ['view' => 'bank.matching', 'view_phase' => 'ready', 'duration_ms' => 1000],
            ['view' => 'bank.matching', 'view_phase' => 'ready', 'duration_ms' => 1001],
            ['view' => 'bank.matching', 'view_phase' => 'preparing', 'duration_ms' => 150],
        ]);
        $this->assertSame([1, 0], array_column($stats, 'over_1000_ms'));
        $this->assertSame([1001, 150], array_column($stats, 'p95_ms'));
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
