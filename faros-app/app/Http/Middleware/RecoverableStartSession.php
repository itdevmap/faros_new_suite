<?php
namespace App\Http\Middleware;

use App\Exceptions\SessionBusy;
use Closure;
use Illuminate\Contracts\Cache\{Factory,LockTimeoutException};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\{SessionManager,Middleware\StartSession};
use Throwable;

/** Same session serialization as Laravel, with owner-only cleanup on fatal/exit. */
class RecoverableStartSession extends StartSession
{
    public function __construct(SessionManager $manager,Factory $cache){parent::__construct($manager,fn()=>$cache);}

    protected function cache($driver)
    {
        $name=$driver??config('cache.default');$store=config('cache.stores.'.$name);
        if(($store['driver']??null)!=='database')return parent::cache($driver);
        // Use the SAME namespace/table/prefix with an independent PDO connection.
        // Releasing a lease at shutdown must neither commit finance nor be rolled back with it.
        $connection=$store['lock_connection']??$store['connection']??config('database.default');
        $alias='faros_session_lock';
        config(['database.connections.'.$alias=>config('database.connections.'.$connection),'cache.stores.'.$alias=>array_replace($store,['connection'=>$alias,'lock_connection'=>$alias])]);
        return parent::cache($alias);
    }

    protected function handleRequestWhileBlocking(Request $request,$session,Closure $next)
    {
        if(!$request->route() instanceof Route)return;
        $seconds=$request->route()->locksFor()?:$this->manager->defaultRouteBlockLockSeconds();
        $wait=$request->route()->waitsFor()??$this->manager->defaultRouteBlockWaitSeconds();
        $lock=$this->cache($this->manager->blockDriver())->lock('session:'.$session->getId(),$seconds)->betweenBlockedAttemptsSleepFor(50);
        try{$lock->block($wait);}catch(LockTimeoutException $e){throw new SessionBusy('SESSION_BUSY',previous:$e);}
        $released=false;$reserve=str_repeat(' ',262144);
        register_shutdown_function(static function()use($lock,&$released,&$reserve){
            $reserve=null;
            if(!$released){try{$lock->release();}catch(Throwable){/* Owner lease still expires; never force unlock another owner. */}}
        });
        try{return $this->handleStatefulRequest($request,$session,$next);}
        finally{$reserve=null;$lock->release();$released=true;}
    }
}
