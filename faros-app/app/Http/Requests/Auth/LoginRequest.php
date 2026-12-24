<?php

namespace App\Http\Requests\Auth;

use App\Services\AuthEventRecorder;
use App\Services\UserNik;
use Illuminate\Database\Eloquent\Builder;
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
        $field = $this->identityField();
        if (is_string($this->input($field))) {
            $value = trim($this->input($field));
            $this->merge([$field => str_contains($value, '@') ? mb_strtolower($value) : strtoupper($value)]);
        }
    }

    public function rules(): array
    {
        $field = $this->identityField();
        $email = $field === 'email' || (is_string($this->input($field)) && str_contains($this->input($field), '@'));

        return [$field => ['bail', 'required', 'string', 'max:254', $email ? 'email' : 'regex:'.UserNik::PATTERN],
            'password' => ['required', 'string', 'max:1024']];
    }

    public function messages(): array
    {
        return ['nik.required' => 'Masukkan NIK Anda.', 'nik.regex' => 'NIK hanya boleh berisi huruf, angka, titik, garis bawah, garis miring atau tanda minus.'];
    }

    private function identityField(): string
    {
        // Accept cached pre-NIK forms during transition; a new NIK field takes precedence.
        return $this->exists('nik') || ! $this->exists('email') ? 'nik' : 'email';
    }

    public function authenticate(): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            app(AuthEventRecorder::class)->record('login.throttled', identity: $this->input($this->identityField()));
            throw ValidationException::withMessages([$this->identityField() => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($this->throttleKey()).' detik.']);
        }

        $identity = $this->input($this->identityField());
        $email = str_contains($identity, '@');
        $nikReady = app(UserNik::class)->ready();
        $credentials = [$email ? 'email' : 'nik' => $identity, 'password' => $this->input('password'), 'is_active' => true];
        if ($email && $nikReady) {
            $credentials['unmapped_nik'] = fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('nik')->orWhere('nik', ''));
        }
        if ((! $email && ! $nikReady) || ! Auth::attempt($credentials)) {
            RateLimiter::hit($this->throttleKey(), 60);
            app(AuthEventRecorder::class)->record('login.failed', identity: $identity);
            throw ValidationException::withMessages([$this->identityField() => 'NIK atau kata sandi tidak sesuai, atau akun tidak aktif.']);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function throttleKey(): string
    {
        return 'login:'.hash_hmac('sha256', mb_strtolower($this->input($this->identityField())).'|'.$this->ip(), config('app.key'));
    }
}
