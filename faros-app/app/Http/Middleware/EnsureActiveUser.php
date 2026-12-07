<?php

namespace App\Http\Middleware;

use App\Services\AuthEventRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            app(AuthEventRecorder::class)->record('session.revoked', $request->user()->id);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Akses akun tidak tersedia. Hubungi administrator.']);
        }

        return $next($request);
    }
}
