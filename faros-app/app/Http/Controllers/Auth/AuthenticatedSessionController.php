<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthEventRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return response()->view('auth.login', ['sessionExpired' => $request->boolean('expired')])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(LoginRequest $request, AuthEventRecorder $audit): RedirectResponse
    {
        $request->authenticate();
        try {
            $audit->record('login.succeeded', Auth::id());
        } catch (\Throwable $error) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw $error;
        }
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(Request $request, AuthEventRecorder $audit): RedirectResponse
    {
        $audit->record('logout', $request->user()->id);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
