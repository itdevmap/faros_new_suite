<?php

namespace Tests\Unit;

use App\Exceptions\SessionBusy;
use App\Http\Middleware\ParallelDisplaySession;
use App\Http\Middleware\RecoverableStartSession;
use App\Models\User;
use Closure;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\MySqlConnection;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\EncryptedStore;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\IsolatedAlgorithmApplication;

/** Actual file-backed sessions/owner locks, no application or QA database bootstrap. */
class ParallelDisplaySessionTest extends TestCase
{
    use IsolatedAlgorithmApplication {
        setUp as private createApplication;
        tearDown as private releaseApplication;
    }

    private string $directory;

    private Repository $cache;

    private array $sessionConfig;

    protected function setUp(): void
    {
        $this->createApplication();
        $this->directory = sys_get_temp_dir().'/faros-session-read-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/sessions', 0700, true);
        $this->cache = new Repository(new FileStore(new Filesystem, $this->directory.'/locks'));
        $this->sessionConfig = ['driver' => 'file', 'lifetime' => 120, 'expire_on_close' => false,
            'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax',
            'partitioned' => false];
        config(['session' => $this->sessionConfig]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $resolved = realpath($this->directory);
        $temporary = realpath(sys_get_temp_dir());
        if ($resolved && $temporary && dirname($resolved) === $temporary
            && str_starts_with(basename($resolved), 'faros-session-read-')) {
            (new Filesystem)->deleteDirectory($resolved);
        }
        $this->releaseApplication();
    }

    private function store(): Store
    {
        return new Store('faros-unit-session', new FileSessionHandler(new Filesystem, $this->directory.'/sessions', 120), str_repeat('s', 40));
    }

    private function seed(): void
    {
        $session = $this->store();
        $session->start();
        $session->put('faros.global_source', ['revision' => 'old-source']);
        $session->put('faros.workspace_period', ['from' => '2026-12-01', 'to' => '2026-12-28']);
        $session->put('_token', 'old-token');
        $session->setPreviousUrl('http://localhost/last-valid-page');
        $session->flash('status', 'Pesan hasil tindakan');
        $session->save();
    }

    private function request(string $method = 'GET', string $name = 'dashboard'): Request
    {
        $request = Request::create('/page', $method);
        if ($method === 'GET') {
            $request->headers->set('Accept', 'application/json');
        }
        $route = (new Route($method, 'page', fn () => null))->name($name)->block(120, 0);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => (new User)->setRawAttributes(['id' => 9, 'is_active' => true]));
        $request->attributes->set('faros.context', ['revision' => 'old-source']);

        return $request;
    }

    private function middleware(Store $session): RecoverableStartSession
    {
        $manager = Mockery::mock(SessionManager::class);
        $manager->shouldReceive('blockDriver')->andReturn('file');
        $manager->shouldReceive('driver')->andReturn($session);
        $manager->shouldReceive('getSessionConfig')->andReturn($this->sessionConfig);

        return new class($manager, Mockery::mock(Factory::class), $this->cache) extends RecoverableStartSession
        {
            public function __construct($manager, $factory, private Repository $repository)
            {
                parent::__construct($manager, $factory);
            }

            protected function cache($driver)
            {
                return $this->repository;
            }

            public function run(Request $request, Store $session, Closure $next)
            {
                return $this->handleRequestWhileBlocking($request, $session, $next);
            }

            protected function handleStatefulRequest(Request $request, $session, Closure $next)
            {
                $request->setLaravelSession($this->startSession($request, $session));
                $response = $next($request);
                $this->storeCurrentUrl($request, $session);
                $this->addCookieToResponse($response, $session);
                $this->saveSession($request);

                return $response;
            }
        };
    }

    public function test_parallel_read_releases_real_owner_lock_and_cannot_restore_an_old_source_or_cookie(): void
    {
        $this->seed();
        $first = $this->store();
        $response = $this->middleware($first)->run($this->request(), $first, function ($request) {
            (new ParallelDisplaySession)->handle($request, fn () => new Response);
            $this->assertSame('Pesan hasil tindakan', $request->session()->get('status'));
            $second = $this->store();
            $this->middleware($second)->run($this->request('POST', 'context.update'), $second, function ($writer) {
                $writer->session()->put('faros.global_source', ['revision' => 'new-source']);
                $writer->session()->put('faros.workspace_period', ['from' => '2026-11-01', 'to' => '2026-12-28']);
                $writer->session()->put('_token', 'new-token');

                return new Response;
            });
            $request->session()->put('faros.global_source', ['revision' => 'stale-source']);
            $request->session()->put('_token', 'stale-token');
            $old = new Response;
            $old->headers->setCookie(new Cookie('faros-unit-session', 'stale-cookie'));
            $old->headers->setCookie(new Cookie('XSRF-TOKEN', 'stale-token'));

            return $old;
        });
        $fresh = $this->store();
        $fresh->start();
        $this->assertSame('new-source', $fresh->get('faros.global_source')['revision']);
        $this->assertSame('2026-11-01', $fresh->get('faros.workspace_period')['from']);
        $this->assertSame('new-token', $fresh->token());
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_readers_overlap_without_saving_late_ui_mutations(): void
    {
        $this->seed();
        $first = $this->store();
        $this->middleware($first)->run($this->request(), $first, function ($request) {
            (new ParallelDisplaySession)->handle($request, fn () => new Response);
            $second = $this->store();
            $this->middleware($second)->run($this->request(), $second, function ($reader) {
                (new ParallelDisplaySession)->handle($reader, fn () => new Response);
                $reader->session()->put('uncommitted-read', true);

                return new Response;
            });
            $request->session()->put('uncommitted-read', true);

            return new Response;
        });
        $fresh = $this->store();
        $fresh->start();
        $this->assertFalse($fresh->has('uncommitted-read'));
    }

    public function test_logout_during_a_read_does_not_allow_the_old_session_to_reappear(): void
    {
        $this->seed();
        $first = $this->store();
        $request = $this->request();
        $request->headers->set('Accept', 'text/html');
        $response = $this->middleware($first)->run($request, $first, function ($request) {
            (new ParallelDisplaySession)->handle($request, fn () => new Response);
            $logout = $this->store();
            $this->middleware($logout)->run($this->request('POST', 'logout'), $logout, function ($writer) {
                $writer->session()->invalidate();

                return new Response;
            });
            $request->session()->put('faros.global_source', ['revision' => 'old-source']);
            $request->session()->flash('control_error', 'Late message');

            return new Response;
        });
        $this->assertFileDoesNotExist($this->directory.'/sessions/'.str_repeat('s', 40));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_invalid_html_filter_keeps_the_previous_page_and_preserves_validation_feedback(): void
    {
        $this->seed();
        $session = $this->store();
        $request = $this->request();
        $request->headers->set('Accept', 'text/html');
        $response = $this->middleware($session)->run($request, $session, function ($read) {
            (new ParallelDisplaySession)->handle($read, fn () => new Response);
            $this->assertSame('http://localhost/last-valid-page', $read->session()->previousUrl());
            $read->session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag(['date' => 'Tanggal tidak valid.'])));
            $read->session()->flash('_old_input', ['date' => 'invalid']);

            return new RedirectResponse($read->session()->previousUrl());
        });
        $fresh = $this->store();
        $fresh->start();
        $this->assertSame('http://localhost/last-valid-page', $response->getTargetUrl());
        $this->assertSame('http://localhost/last-valid-page', $fresh->previousUrl());
        $this->assertSame('Tanggal tidak valid.', $fresh->get('errors')->first('date'));
        $this->assertSame(['date' => 'invalid'], $fresh->get('_old_input'));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_successful_read_remembers_navigation_without_erasing_a_new_writer_message(): void
    {
        $this->seed();
        $session = $this->store();
        $request = $this->request();
        $request->headers->set('Accept', 'text/html');
        $this->middleware($session)->run($request, $session, function ($read) {
            (new ParallelDisplaySession)->handle($read, fn () => new Response);
            $writer = $this->store();
            $this->middleware($writer)->run($this->request('POST', 'bank.create'), $writer, function ($write) {
                $write->session()->flash('status', 'Hasil tindakan terbaru');

                return new Response;
            });
            $read->session()->put('stale-reader-change', true);

            return new Response;
        });
        $fresh = $this->store();
        $fresh->start();
        $this->assertSame('http://localhost/page', $fresh->previousUrl());
        $this->assertSame('Hasil tindakan terbaru', $fresh->get('status'));
        $this->assertFalse($fresh->has('stale-reader-change'));
    }

    public function test_old_source_cannot_append_late_feedback_or_replace_new_navigation(): void
    {
        $this->seed();
        $session = $this->store();
        $request = $this->request();
        $request->headers->set('Accept', 'text/html');
        $this->middleware($session)->run($request, $session, function ($read) {
            (new ParallelDisplaySession)->handle($read, fn () => new Response);
            $writer = $this->store();
            $this->middleware($writer)->run($this->request('POST', 'context.update'), $writer, function ($write) {
                $write->session()->put('faros.global_source', ['revision' => 'new-source']);
                $write->session()->setPreviousUrl('http://localhost/new-source');
                $write->session()->flash('status', 'Sumber terbaru');

                return new Response;
            });
            $read->session()->flash('control_error', 'Pesan dari sumber lama');

            return new Response;
        });
        $fresh = $this->store();
        $fresh->start();
        $this->assertSame('new-source', $fresh->get('faros.global_source')['revision']);
        $this->assertSame('http://localhost/new-source', $fresh->previousUrl());
        $this->assertSame('Sumber terbaru', $fresh->get('status'));
        $this->assertFalse($fresh->has('control_error'));
    }

    public function test_html_filters_are_checkpointed_only_after_the_controller_prepares_them(): void
    {
        $this->seed();
        $request = $this->request(name: 'workspace.show');
        $request->headers->set('Accept', 'text/html');
        $session = $this->store();
        $this->middleware($session)->run($request, $session, function ($read) {
            (new ParallelDisplaySession)->handle($read, fn () => new Response);
            $this->assertNull($read->attributes->get('faros.session_read_detached'));
            $read->session()->put('faros.workspace_period', ['from' => '2026-11-01', 'to' => '2026-12-28']);
            RecoverableStartSession::checkpointForDisplayRead($read);
            $this->assertTrue($read->attributes->get('faros.session_read_detached'));
            $fresh = $this->store();
            $fresh->start();
            $this->assertSame('2026-11-01', $fresh->get('faros.workspace_period')['from']);
            $this->assertSame('Pesan hasil tindakan', $read->session()->get('status'));

            return new Response;
        });
    }

    public function test_writes_still_serialize_and_a_reader_cannot_steal_a_writer_lock(): void
    {
        $this->seed();
        $writer = $this->store();
        $this->middleware($writer)->run($this->request('POST', 'context.update'), $writer, function ($request) {
            (new ParallelDisplaySession)->handle($request, fn () => new Response);
            $reader = $this->store();
            try {
                $this->middleware($reader)->run($this->request(), $reader, fn () => $this->fail('Writer lock was bypassed.'));
                $this->fail('The second request acquired a live writer lock.');
            } catch (SessionBusy) {
                $this->assertTrue(true);
            }

            return new Response;
        });
    }

    public function test_session_handler_uses_an_independent_connection_and_keeps_encryption_and_cookie_identity(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions',
            'database.default' => 'mysql', 'database.connections.mysql' => ['driver' => 'mysql', 'database' => 'fixture']]);
        $finance = new MySqlConnection(fn () => throw new \LogicException('NO_DATABASE_ACCESS'));
        $state = new MySqlConnection(fn () => throw new \LogicException('NO_DATABASE_ACCESS'));
        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldReceive('connection')->once()->with('faros_session_state')->andReturn($state);
        app()->instance('db', $database);
        $encrypted = new EncryptedStore('kept-cookie', new DatabaseSessionHandler($finance, 'sessions', 120), app('encrypter'));
        $manager = Mockery::mock(SessionManager::class);
        $manager->shouldReceive('driver')->once()->andReturn($encrypted);
        $middleware = new RecoverableStartSession($manager, Mockery::mock(Factory::class));
        $session = $middleware->getSession($this->request());
        $this->assertSame($encrypted, $session);
        $this->assertSame('kept-cookie', $session->getName());
        $this->assertSame($state, (new ReflectionProperty(DatabaseSessionHandler::class, 'connection'))->getValue($session->getHandler()));
        $this->assertNotSame($finance, $state);
        $this->assertSame(config('database.connections.mysql'), config('database.connections.faros_session_state'));
    }

    public function test_authentication_source_changes_oauth_and_session_writing_discovery_are_excluded(): void
    {
        foreach (['context.index', 'master.discovery.status', 'gmail.authorize', 'login'] as $name) {
            $this->assertFalse(ParallelDisplaySession::supports($this->request(name: $name)));
        }
        foreach (['context.update', 'logout', 'bank.create', 'ar.analyze'] as $name) {
            $this->assertFalse(ParallelDisplaySession::supports($this->request('POST', $name)));
        }
        foreach (['dashboard', 'bank.workspace.summary', 'bank.worker.status', 'reports.index', 'runtime.processes.status'] as $name) {
            $this->assertTrue(ParallelDisplaySession::supports($this->request(name: $name)));
        }
    }
}
