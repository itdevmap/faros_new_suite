<?php

namespace Tests\Feature;

use App\Support\DatabaseUnavailableResponse;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\TestCase;

class DatabaseUnavailableResponseTest extends TestCase
{
    private function failure(int $code = 2002): PDOException
    {
        $error = new PDOException('PRIVATE_CONNECTION_DETAILS', $code);
        $error->errorInfo = ['HY000', $code, 'PRIVATE_CONNECTION_DETAILS'];
        return $error;
    }

    public function test_connection_failure_during_session_start_is_safe_without_auth_or_loaded_session(): void
    {
        $error = $this->failure();
        app('session')->extend('qa_unavailable', fn () => new class($error) implements \SessionHandlerInterface {
            public function __construct(private PDOException $error) {}
            public function open(string $path, string $name): bool { return true; }
            public function close(): bool { return true; }
            public function read(string $id): string|false { throw $this->error; }
            public function write(string $id, string $data): bool { throw new \RuntimeException('Session must not save after failed start'); }
            public function destroy(string $id): bool { throw new \RuntimeException('Do not discard sessions'); }
            public function gc(int $max_lifetime): int|false { return 0; }
        });
        config(['session.driver'=>'qa_unavailable','session.block'=>false]); app('session')->forgetDrivers();
        $this->get('/login')->assertStatus(503)->assertHeader('X-Faros-Database-Unavailable','1')
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Retry-After','5')
            ->assertSee('Koneksi data belum siap')->assertSee('data-database-retry',false)
            ->assertDontSee('PRIVATE_CONNECTION_DETAILS')->assertDontSee('name="_token"',false);
    }

    public function test_query_wrapper_is_sanitized_and_only_connectivity_reporting_is_suppressed(): void
    {
        $wrapped = new QueryException('mysql', 'SELECT PRIVATE_SQL WHERE token = ?', ['PRIVATE_BINDING'], $this->failure());
        Route::middleware('web')->get('/qa-db-outage', fn () => throw $wrapped);
        $this->get('/qa-db-outage')->assertStatus(503)->assertDontSee('PRIVATE_SQL')->assertDontSee('PRIVATE_BINDING')->assertDontSee('SQLSTATE');
        $this->assertFalse(app(ExceptionHandler::class)->shouldReport($wrapped));
        foreach ([1045, 1064, 1205, 1213, 1452] as $code) {
            $error = $this->failure($code);
            $this->assertFalse(DatabaseUnavailableResponse::matches($error));
            $this->assertTrue(app(ExceptionHandler::class)->shouldReport($error));
        }
    }

    public function test_post_response_never_offers_resubmit_or_auto_retry(): void
    {
        Route::middleware('web')->post('/qa-db-post', fn () => throw $this->failure(2013));
        $this->post('/qa-db-post')->assertStatus(503)->assertSee('Pengiriman tidak diulang otomatis')
            ->assertDontSee('data-database-retry',false)->assertDontSee('<form',false)->assertDontSee('name="_token"',false);
    }

    public function test_wrapped_disconnect_is_handled_without_replacing_explicit_http_denials(): void
    {
        Route::middleware('web')->get('/qa-db-wrapper', fn () => throw new \RuntimeException('PRIVATE_LAYER',0,$this->failure()));
        $this->get('/qa-db-wrapper')->assertStatus(503)->assertDontSee('PRIVATE_LAYER');
        Route::middleware('web')->get('/qa-db-denied', fn () => throw new \Symfony\Component\HttpKernel\Exception\HttpException(403,'Denied',$this->failure()));
        $this->get('/qa-db-denied')->assertForbidden();
    }

    public function test_json_response_has_no_diagnostics_and_preserves_retry_safety(): void
    {
        Route::middleware('web')->match(['GET','POST'], '/qa-db-json', fn () => throw $this->failure());
        $this->getJson('/qa-db-json')->assertStatus(503)->assertJsonPath('code','DATABASE_UNAVAILABLE')
            ->assertJsonPath('retry_safe',true)->assertJsonPath('retry_after',5)->assertDontSee('PRIVATE_CONNECTION_DETAILS');
        $this->postJson('/qa-db-json')->assertStatus(503)->assertJsonPath('retry_safe',false);
    }

    public function test_render_does_not_resolve_user_and_retains_other_http_errors(): void
    {
        $request=Request::create('/login'); $request->setUserResolver(fn () => throw new \RuntimeException('Auth must not be read'));
        $response=app(DatabaseUnavailableResponse::class)->render($request);
        $this->assertSame(503,$response->getStatusCode()); $this->assertFalse($request->hasSession());
        $this->assertFalse(DatabaseUnavailableResponse::matches(new \DomainException('OTHER_FAILURE')));
        Route::middleware('web')->get('/qa-forbidden', fn () => abort(403)); $this->get('/qa-forbidden')->assertForbidden();
        $this->get('/qa-nonexistent-page')->assertNotFound();
    }

    public function test_failure_telemetry_uses_sanitized_service_unavailable_status(): void
    {
        $recorded=[];
        $this->mock(\App\Services\OperationalTelemetry::class)->shouldReceive('record')->andReturnUsing(function($row)use(&$recorded){$recorded[]=$row;});
        Route::middleware('web')->get('/qa-db-telemetry', fn () => throw $this->failure());
        $this->get('/qa-db-telemetry')->assertStatus(503);
        $outage=array_values(array_filter($recorded,fn($row)=>($row['event']??null)==='database.unavailable'));
        $requests=array_values(array_filter($recorded,fn($row)=>str_starts_with($row['event']??'','request.')));
        $this->assertCount(1,$outage); $this->assertSame(503,$outage[0]['status']); $this->assertSame('DATABASE_UNAVAILABLE',$outage[0]['reason']);
        $this->assertNotEmpty($requests); foreach ($requests as $row) { $this->assertSame(503,$row['status']); }
        $this->assertStringNotContainsString('PRIVATE_CONNECTION_DETAILS',json_encode($recorded));
    }
}
