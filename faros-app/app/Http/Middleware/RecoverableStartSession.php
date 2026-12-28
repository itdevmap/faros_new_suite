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
    private const CHECKPOINT = 'faros.session_read_checkpoint';
    private const SNAPSHOT = 'faros.session_read_snapshot';
    private const REMEMBER_URL = 'faros.session_read_success';
    private ?Request $blockingRequest = null;

    public function __construct(SessionManager $manager,Factory $cache){parent::__construct($manager,fn()=>$cache);}

    public function getSession(Request $request)
    {
        $session = parent::getSession($request);
        if (config('session.driver') === 'database' && $session->getHandler() instanceof \Illuminate\Session\DatabaseSessionHandler) {
            $base = config('session.connection') ?: config('database.default');
            $settings = config('database.connections.'.$base);
            if (is_array($settings) && in_array($settings['driver'] ?? null, ['mysql', 'mariadb'], true)) {
                // Session checkpoints must commit independently of a long finance read.
                $alias = 'faros_session_state';
                config(['database.connections.'.$alias => $settings]);
                $session->setHandler(new \Illuminate\Session\DatabaseSessionHandler(
                    app('db')->connection($alias), config('session.table'), (int) config('session.lifetime'), app(),
                ));
            }
        }

        return $session;
    }

    public static function checkpointForDisplayRead(Request $request): void
    {
        self::releaseForDisplayRead($request, true);
    }

    /** Called only after catalogue authentication, CSRF, source and company authorization. */
    public static function releaseForAllocationRead(Request $request): void
    {
        self::releaseForDisplayRead($request);
    }

    public static function releaseForDisplayRead(Request $request, bool $checkpoint = false): void
    {
        if ($request->attributes->get(self::READ_ONLY)) { return; }
        $dashboard = $request->isMethod('GET') && $request->routeIs('dashboard');
        $catalogue = $request->expectsJson() && $request->routeIs('bank.allocation.documents', 'bank.allocation.documents.search');
        $bankDisplay = $request->isMethod('GET') && $request->routeIs('workspace.show')
            && $request->route('module') === 'bank' && $request->attributes->get('faros.bank_content_read') === true;
        $checkpointRead = $checkpoint && ParallelDisplaySession::supports($request);
        if (!$request->user() || !$request->hasSession() || !($dashboard || $catalogue || $bankDisplay || $checkpointRead)) { return; }
        if ($request->attributes->get(self::LOCKED_SESSION) !== $request->session()->getId()
            || (!is_array($request->attributes->get('faros.context')) && !($checkpointRead && $request->attributes->has('faros.context')))) { return; }
        $lock = $request->attributes->get(self::OWNER);
        if (!$lock instanceof \Illuminate\Contracts\Cache\Lock) { return; }
        if ($checkpoint) {
            $save = $request->attributes->get(self::CHECKPOINT);
            if (!is_callable($save)) { return; }
            $save();
        }
        $request->attributes->set(self::READ_ONLY, true);
        $lock->release();
    }

    protected function saveSession($request)
    {
        if (!$request->attributes->get(self::READ_ONLY)) { parent::saveSession($request); }
        else { $this->saveReadEffects($request); }
    }

    /** Merge only navigation/flash effects; never restore a reader's auth or source. */
    private function saveReadEffects(Request $request): void
    {
        $baseline = $request->attributes->get(self::SNAPSHOT);
        if (!is_array($baseline) || $request->session()->getId() !== $request->attributes->get(self::LOCKED_SESSION)) { return; }
        $session = $request->session();
        $flash = array_values(array_diff($session->get('_flash.new', []), \Illuminate\Support\Arr::get($baseline, '_flash.new', [])));
        $flash = array_intersect($flash, ['errors', '_old_input', 'status', 'control_error', 'report_error']);
        $previous = $request->attributes->get(self::REMEMBER_URL) ? $session->get('_previous') : null;
        if (!$flash && ($previous === null || $previous === ($baseline['_previous'] ?? null))) { return; }
        $lock = $request->attributes->get(self::OWNER);
        if (!$lock instanceof \Illuminate\Contracts\Cache\Lock || !$lock->get()) { return; }
        try {
            $fresh = clone $session;
            $fresh->flush();
            $fresh->start();
            $guard = ['_token', \App\Services\GlobalSourceContext::KEY, 'faros.workspace_period', 'faros.document_period'];
            foreach (array_keys($baseline) as $key) { if (str_starts_with($key, 'login_')) { $guard[] = $key; } }
            foreach ($guard as $key) {
                if ($fresh->get($key) !== \Illuminate\Support\Arr::get($baseline, $key)) { return; }
            }
            $changed = false;
            foreach ($flash as $key) {
                if (!$fresh->has($key) || $fresh->get($key) === \Illuminate\Support\Arr::get($baseline, $key)) {
                    $fresh->flash($key, $session->get($key));
                    $changed = true;
                }
            }
            if ($previous !== null && $fresh->get('_previous') === ($baseline['_previous'] ?? null)) {
                $fresh->put('_previous', $previous);
                $changed = true;
            }
            if ($changed) {
                $fresh->keep($fresh->get('_flash.old', []));
                $fresh->save();
            }
        } finally { $lock->release(); }
    }

    protected function addCookieToResponse(\Symfony\Component\HttpFoundation\Response $response, \Illuminate\Contracts\Session\Session $session)
    {
        if ($this->blockingRequest?->attributes->get(self::READ_ONLY)) {
            $this->blockingRequest->attributes->set(self::REMEMBER_URL,
                $response->isSuccessful() && !$this->blockingRequest->expectsJson());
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
        $request->attributes->set(self::CHECKPOINT, function () use ($request, $session): void {
            $visible = $session->all();
            $request->attributes->set(self::SNAPSHOT, $visible);
            try { $session->save(); }
            finally { $session->replace($visible); }
        });
        $released=false;$reserve=str_repeat(' ',262144);
        register_shutdown_function(static function()use($lock,&$released,&$reserve){
            $reserve=null;
            if(!$released){try{$lock->release();}catch(Throwable){/* Owner lease still expires; never force unlock another owner. */}}
        });
        try{return $this->handleStatefulRequest($request,$session,$next);}
        finally{$reserve=null;$lock->release();$released=true;$this->blockingRequest=null;$request->attributes->remove(self::OWNER);$request->attributes->remove(self::LOCKED_SESSION);$request->attributes->remove(self::CHECKPOINT);$request->attributes->remove(self::SNAPSHOT);$request->attributes->remove(self::REMEMBER_URL);}
    }
}
