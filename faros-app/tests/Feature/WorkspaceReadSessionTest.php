<?php

namespace Tests\Feature;

use App\Http\Middleware\RecoverableStartSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceReadSessionTest extends TestCase
{
    public function test_workspace_read_preserves_validation_feedback_and_period_under_the_original_session_lock(): void
    {
        config(['session.driver' => 'file', 'cache.default' => 'file']);
        $id = Str::random(40);
        $request = Request::create('/workspace/ar');
        $request->cookies->set(config('session.cookie'), $id);
        $route = (new Route(['GET'], 'workspace/{module}', fn () => null))->name('workspace.show')->block(120, 0);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => (new User)->forceFill(['id' => 1]));
        $request->attributes->set('faros.context', ['source_id' => 1, 'revision' => 'qa']);
        $response = app(RecoverableStartSession::class)->handle($request, function ($request) use ($id) {
            $request->session()->put('selected-period', 'current');
            RecoverableStartSession::releaseForDisplayRead($request);
            $competing = Cache::store('file')->lock('session:'.$id, 10);
            $this->assertFalse($competing->get());
            $request->session()->flash('validation-feedback', 'Invalid filter');

            return redirect('/workspace/ar');
        });
        $fresh = clone $request->session();
        $fresh->flush();
        $fresh->setId($id);
        $fresh->start();
        $this->assertSame('current', $fresh->get('selected-period'));
        $this->assertSame('Invalid filter', $fresh->get('validation-feedback'));
        $this->assertNotEmpty($response->headers->getCookies());
        $lock = Cache::store('file')->lock('session:'.$id, 10);
        $this->assertTrue($lock->get());
        $lock->release();
        $fresh->getHandler()->destroy($id);
    }
}
