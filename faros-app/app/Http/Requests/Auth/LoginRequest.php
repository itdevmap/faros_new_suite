<?php

namespace App\Http\Requests\Auth;

use App\Services\AuthEventRecorder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:254'], 'password' => ['required', 'string', 'max:1024']];
    }

    public function authenticate(): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            app(AuthEventRecorder::class)->record('login.throttled', identity: $this->input('email'));
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($this->throttleKey()).' detik.']);
        }

        if (! Auth::attempt(['email' => $this->input('email'), 'password' => $this->input('password'), 'is_active' => true])) {
            RateLimiter::hit($this->throttleKey(), 60);
            app(AuthEventRecorder::class)->record('login.failed', identity: $this->input('email'));
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai, atau akun tidak aktif.']);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function throttleKey(): string
    {
        return 'login:'.hash_hmac('sha256', $this->input('email').'|'.$this->ip(), config('app.key'));
    }
}
