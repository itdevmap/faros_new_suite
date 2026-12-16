<?php

namespace App\Support;

use Illuminate\Http\Request;
use PDOException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Infrastructure failure only; rendering must work before sessions/auth load. */
class DatabaseUnavailableResponse
{
    public static function matches(Throwable $error): bool
    {
        for ($depth = 0; $error && $depth < 8; $depth++, $error = $error->getPrevious()) {
            if ($error instanceof PDOException) {
                $code = (int) ($error->errorInfo[1] ?? $error->getCode());
                if (in_array($code, [1040, 2002, 2003, 2006, 2013, 2055], true)) { return true; }
            }
        }
        return false;
    }

    public function render(Request $request): Response
    {
        $retrySafe = $request->isMethod('GET') || $request->isMethod('HEAD');
        $headers = ['Retry-After'=>'5', 'Cache-Control'=>'no-store, private', 'X-Content-Type-Options'=>'nosniff',
            'X-Frame-Options'=>'DENY', 'Referrer-Policy'=>'same-origin', 'X-Faros-Database-Unavailable'=>'1'];
        app(\App\Services\OperationalTelemetry::class)->record(['event'=>'database.unavailable',
            'request_id'=>$request->attributes->get('request_id'), 'route'=>$request->route()?->getName() ?? 'unrouted',
            'method'=>$request->method(), 'status'=>503, 'reason'=>'DATABASE_UNAVAILABLE']);
        if ($request->expectsJson()) {
            return response()->json(['code'=>'DATABASE_UNAVAILABLE', 'message'=>'Koneksi penyimpanan data belum siap.',
                'retry_after'=>5, 'retry_safe'=>$retrySafe], 503, $headers);
        }
        return response()->view('errors.database-unavailable', compact('retrySafe'), 503, $headers);
    }
}
