<?php
namespace Tests\Feature;

use App\Exceptions\SessionBusy;
use App\Http\Middleware\RecoverableStartSession;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\{Cache,DB,Route as Routes};
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SessionRecoveryTest extends TestCase
{
    use DatabaseTransactions;
    private function middleware():RecoverableStartSession{return app(RecoverableStartSession::class);}
    private function store(){return (new class(app(\Illuminate\Session\SessionManager::class),app(\Illuminate\Contracts\Cache\Factory::class)) extends RecoverableStartSession{public function store(){return $this->cache($this->manager->blockDriver());}})->store();}
    private function request(string $id):Request{$r=Request::create('/qa-session','GET');$r->cookies->set(config('session.cookie'),$id);$route=(new Route(['GET'],'qa-session',fn()=>null))->block(120,0);$r->setRouteResolver(fn()=>$route);return $r;}
    public function test_session_busy_before_session_start_does_not_release_other_owner_or_execute_action():void{
        config(['cache.default'=>'database']);$store=$this->store();$id=Str::random(40);$held=$store->lock('session:'.$id,20);$this->assertTrue($held->get());$request=$this->request($id);$executed=false;
        try{$this->middleware()->handle($request,function()use(&$executed){$executed=true;return new Response('wrong');});$this->fail('Lock must block request');}catch(SessionBusy){$this->assertFalse($executed);$this->assertFalse($request->hasSession());$this->assertFalse($store->lock('session:'.$id,20)->get());}finally{$held->release();}
        $next=$store->lock('session:'.$id,20);$this->assertTrue($next->get());$next->release();
    }
    public function test_database_lock_is_same_namespace_as_legacy_but_independent_of_financial_transaction():void{
        config(['cache.default'=>'database']);$store=$this->store();
        // Legacy middleware acquires its lease before the request's finance transaction.
        // Model that committed lease, outside this test's outer rollback transaction.
        config(['database.connections.qa_legacy_session_lock'=>config('database.connections.mysql'),'cache.stores.qa_legacy_session_lock'=>array_replace(config('cache.stores.database'),['connection'=>'qa_legacy_session_lock','lock_connection'=>'qa_legacy_session_lock'])]);
        $legacy=Cache::store('qa_legacy_session_lock');$this->assertSame(Cache::store('database')->getStore()->getPrefix(),$store->getStore()->getPrefix());
        $id=Str::random(40);$held=$legacy->lock('session:'.$id,20);$this->assertTrue($held->get());try{$this->assertFalse($store->lock('session:'.$id,20)->get());}finally{$held->release();}
        $this->assertNotSame(DB::connection()->getPdo(),DB::connection('faros_session_lock')->getPdo());$this->assertSame(config('database.connections.mysql.database'),config('database.connections.faros_session_lock.database'));
    }
    public function test_normal_and_exception_paths_release_only_their_own_lease():void{
        config(['cache.default'=>'database']);foreach([false,true] as $throw){$id=Str::random(40);try{$this->middleware()->handle($this->request($id),function()use($throw){if($throw)throw new \DomainException('QA_REQUEST_FAILED');return new Response('ok');});}catch(\DomainException $e){$this->assertSame('QA_REQUEST_FAILED',$e->getMessage());}$next=$this->store()->lock('session:'.$id,20);$this->assertTrue($next->get());$next->release();}
    }
    public function test_old_request_cannot_release_successor_after_lease_expiry():void{
        config(['cache.default'=>'database']);$id=Str::random(40);$successor=null;
        try{$this->middleware()->handle($this->request($id),function()use($id,&$successor){$this->travel(121)->seconds();$successor=$this->store()->lock('session:'.$id,120);$this->assertTrue($successor->get());return new Response('ok');});$this->assertFalse($this->store()->lock('session:'.$id,20)->get());}finally{$this->travelBack();$successor?->release();}
    }
    public function test_fatal_execution_exit_and_aborted_transaction_release_session_without_committing_work():void{
        config(['cache.default'=>'database']);foreach(['exit','fatal','rollback'] as $mode){$id=Str::random(40);$probe='qa-session-'.bin2hex(random_bytes(16));$process=new Process([PHP_BINARY,'-d','memory_limit=256M',base_path('tests/Fixtures/session-termination.php'),$mode,$id,$probe],base_path());$process->setTimeout(15);$process->run();$this->assertNotSame(90,$process->getExitCode(),'Probe exact-target guard');$this->assertNotSame(91,$process->getExitCode(),'Termination must happen');$this->assertSame($mode==='fatal'?255:23,$process->getExitCode());$next=$this->store()->lock('session:'.$id,20);$free=$next->get();$this->assertTrue($free,'Own synthetic session lock must recover after '.$mode);if($free)$next->release();$this->assertFalse(DB::connection('faros_session_lock')->table('cache')->where('key',$probe)->exists(),'Uncommitted work must roll back');}
    }
    public function test_get_post_and_json_busy_responses_work_without_loaded_user_or_session():void{
        Routes::middleware('web')->match(['GET','POST'],'/qa-session-busy',fn()=>throw new SessionBusy('SESSION_BUSY'));
        $this->get('/qa-session-busy')->assertStatus(423)->assertHeader('X-Faros-Session-Busy','1')->assertHeader('Retry-After','2')->assertSee('data-retry-safe="1"',false)->assertSee('Sesi sedang menyelesaikan')->assertDontSee('name="_token"',false);
        $this->post('/qa-session-busy')->assertStatus(423)->assertSee('data-retry-safe="0"',false)->assertSee('Pengiriman tidak diulang otomatis')->assertDontSee('data-busy-retry',false);
        $this->getJson('/qa-session-busy')->assertStatus(423)->assertJsonPath('code','SESSION_BUSY')->assertJsonPath('retry_safe',true);$this->postJson('/qa-session-busy')->assertStatus(423)->assertJsonPath('retry_safe',false);
    }
    public function test_non_session_cache_busy_is_not_reported_as_a_session_conflict():void{
        Routes::middleware('web')->get('/qa-resource-busy',fn()=>throw new LockTimeoutException());$this->getJson('/qa-resource-busy')->assertStatus(503)->assertJsonPath('code','RESOURCE_BUSY')->assertHeaderMissing('X-Faros-Session-Busy');
    }
    public function test_all_authenticated_routes_keep_original_serialization_and_recovery_is_installed():void{
        $count=0;foreach(Routes::getRoutes() as $route){if(in_array('auth',$route->middleware(),true)){$count++;$this->assertSame(120,$route->locksFor());$this->assertSame(15,$route->waitsFor());}}
        $this->assertGreaterThan(50,$count);$web=app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'];$this->assertContains(RecoverableStartSession::class,$web);$this->assertNotContains(\Illuminate\Session\Middleware\StartSession::class,$web);
    }
}
