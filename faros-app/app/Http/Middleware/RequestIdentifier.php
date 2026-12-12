<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestIdentifier
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid();
        $request->attributes->set('request_id', $id);
        $gmailCallback = $request->is('gmail/callback');
        if ($gmailCallback) {
            $request->attributes->set('faros.gmail_state', $request->query('state'));
            $request->attributes->set('faros.gmail_code', $request->query->has('error') ? null : $request->query('code'));
            $request->query->replace([]);
            $request->server->set('QUERY_STRING', '');
        }
        $response = $next($request);
        $response->headers->set('X-Request-ID', $id);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', $gmailCallback ? 'no-referrer' : ($response->headers->get('Referrer-Policy') ?? 'same-origin'));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
