<?php
namespace App\Http\Middleware;

use App\Exceptions\SessionBusy;
use Closure;
use Illuminate\Contracts\Cache\{Factory,LockTimeoutException};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\{SessionManager,Middleware\StartSession};
use Throwable;

/** Serialized session changes; authorized catalogue reads detach without saving stale state. */
class RecoverableStartSession extends StartSession
{
    private const OWNER = 'faros.session_read_owner';
    private const READ_ONLY = 'faros.session_read_detached';
    private const LOCKED_SESSION = 'faros.session_read_id';
    private ?Request $blockingRequest = null;

    public function __construct(SessionManager $manager,Factory $cache){parent::__construct($manager,fn()=>$cache);}

    /** Called only after catalogue authentication, CSRF, source and company authorization. */
    public static function releaseForAllocationRead(Request $request): void
    {
        self::releaseForDisplayRead($request);
    }

    public static function releaseForDisplayRead(Request $request): void
    {
        $dashboard = $request->isMethod('GET') && $request->routeIs('dashboard');
        $catalogue = $request->expectsJson() && $request->routeIs('bank.allocation.documents', 'bank.allocation.documents.search');
        if (!$request->user() || !$request->hasSession() || !($dashboard || $catalogue)) { return; }
        if ($request->attributes->get(self::LOCKED_SESSION) !== $request->session()->getId()
            || !is_array($request->attributes->get('faros.context'))) { return; }
        $lock = $request->attributes->get(self::OWNER);
        if (!$lock instanceof \Illuminate\Contracts\Cache\Lock) { return; }
        $request->attributes->set(self::READ_ONLY, true);
        $lock->release();
    }

    protected function saveSession($request)
    {
        if (!$request->attributes->get(self::READ_ONLY)) { parent::saveSession($request); }
    }

    protected function addCookieToResponse(\Symfony\Component\HttpFoundation\Response $response, \Illuminate\Contracts\Session\Session $session)
    {
        if ($this->blockingRequest?->attributes->get(self::READ_ONLY)) {
            // A late read must not overwrite cookies/source saved by another tab or logout.
            foreach ($response->headers->getCookies() as $cookie) {
                if (in_array($cookie->getName(), [$session->getName(), 'XSRF-TOKEN'], true)) {
                    $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
                }
            }
            return;
        }
        parent::addCookieToResponse($response, $session);
    }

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
        $this->blockingRequest = $request;
        $request->attributes->set(self::OWNER, $lock);
        $request->attributes->set(self::LOCKED_SESSION, $session->getId());
        $released=false;$reserve=str_repeat(' ',262144);
        register_shutdown_function(static function()use($lock,&$released,&$reserve){
            $reserve=null;
            if(!$released){try{$lock->release();}catch(Throwable){/* Owner lease still expires; never force unlock another owner. */}}
        });
        try{return $this->handleStatefulRequest($request,$session,$next);}
        finally{$reserve=null;$lock->release();$released=true;$this->blockingRequest=null;$request->attributes->remove(self::OWNER);$request->attributes->remove(self::LOCKED_SESSION);}
    }
}
