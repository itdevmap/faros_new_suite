<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequestIdentifier;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [RequestIdentifier::class]);
        $middleware->web(replace: [\Illuminate\Session\Middleware\StartSession::class=>\App\Http\Middleware\RecoverableStartSession::class]);
        $middleware->web(append: [\App\Http\Middleware\ApplyGlobalSource::class]);
        $middleware->alias(['active' => EnsureActiveUser::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['username', 'password']);
        // A disconnected session/cache DB can fail before auth is available.
        // Keep SQL/bindings/connection credentials out of the outage log/response.
        $exceptions->dontReportWhen(fn (\Throwable $error) => \App\Support\DatabaseUnavailableResponse::matches($error));
        $exceptions->render(function (\Throwable $error, \Illuminate\Http\Request $request) {
            if (!$error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && \App\Support\DatabaseUnavailableResponse::matches($error)) {
                return app(\App\Support\DatabaseUnavailableResponse::class)->render($request);
            }
        });
        $exceptions->dontReport([\App\Exceptions\SessionBusy::class]);
        $exceptions->render(fn(\App\Exceptions\SessionBusy $exception,\Illuminate\Http\Request $request)=>app(\App\Support\BusyResponse::class)->render($request));
        $exceptions->render(fn(\Illuminate\Contracts\Cache\LockTimeoutException $exception,\Illuminate\Http\Request $request)=>app(\App\Support\BusyResponse::class)->render($request,false));
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception, \Illuminate\Http\Request $request) {
            if ($request->user() && !$request->expectsJson() && in_array($exception->getStatusCode(), [403,404,405,409,419,422,423,429,500,503], true)) {
                return response()->view('errors.premium', ['statusCode' => $exception->getStatusCode(), 'operational' => true, 'preview' => ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString()]], $exception->getStatusCode(), $exception->getHeaders());
            }
        });
    })->create();
