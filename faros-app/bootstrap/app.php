<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequestIdentifier;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
        $exceptions->dontFlash(['username', 'nik', 'email', 'password', 'account_number', 'card_name', 'last_four', 'card_correction', 'gl_account', 'mailbox_address', 'allowed_senders', 'subject_filter']);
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
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesi login berakhir. Silakan masuk kembali.'], 401, [
                    'Cache-Control' => 'private, no-store',
                    'X-Faros-Session-Expired' => '1',
                ]);
            }
        });
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            $status = $exception->getStatusCode();
            if ($status === 419) {
                if (!$request->user()) {
                    $headers = ['Cache-Control' => 'private, no-store', 'X-Faros-Session-Expired' => '1'];
                    return $request->expectsJson()
                        ? response()->json(['message' => 'Sesi login berakhir. Silakan masuk kembali.'], 419, $headers)
                        : redirect()->route('login', ['expired' => 1], 303, $headers);
                }
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Sesi formulir telah berakhir. Muat ulang halaman sebelum melanjutkan.'], 419, [
                        'Cache-Control' => 'private, no-store',
                    ]);
                }
            }
            if ($request->user() && !$request->expectsJson() && in_array($status, [403,404,405,409,419,422,423,429,500,503], true)) {
                return response()->view('errors.premium', ['statusCode' => $status, 'operational' => true, 'preview' => ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString()]], $status, $exception->getHeaders());
            }
        });
    })->create();
