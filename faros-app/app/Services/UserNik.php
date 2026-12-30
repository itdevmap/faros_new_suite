<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Reads and assigns FAROS account NIKs. */
class UserNik
{
    public const PATTERN = '~^[A-Za-z0-9][A-Za-z0-9._/-]{0,63}$~D';

    public function ready(): bool
    {
        return Schema::hasColumn('users', 'nik');
    }

    public function forAccount(User $user): ?string
    {
        $nik = $user->nik ?? null;

        return is_string($nik) && preg_match(self::PATTERN, $nik) === 1 ? $nik : null;
    }

    public function assign(User $actor, int $userId, #[\SensitiveParameter] array $input): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.users');
        if (! $this->ready()) {
            throw ValidationException::withMessages(['nik' => 'Kolom NIK belum tersedia. Terapkan migrasi NIK terlebih dahulu.']);
        }
        if (is_string($input['nik'] ?? null)) {
            $input['nik'] = strtoupper(trim($input['nik']));
        }
        $data = Validator::make($input, ['nik' => ['required', 'string', 'max:64', 'regex:'.self::PATTERN, Rule::unique('users', 'nik')->ignore($userId)]],
            ['nik.regex' => 'NIK hanya boleh berisi huruf, angka, titik, garis bawah, garis miring atau tanda minus.'])->validate();
        try {
            DB::transaction(function () use ($actor, $userId, $data) {
                app(AccessControl::class)->lockForMutation($actor, 'admin.users');
                $target = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                if ($target->nik === $data['nik']) {
                    return;
                }
                $target->nik = $data['nik'];
                $target->save();
                app(AuditTrailService::class)->append('security', 'user.nik_changed', 'user', $target->id, $actor->id,
                    after: ['reason_code' => 'USER_NIK_ASSIGNED']);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nik' => 'NIK sudah digunakan oleh akun lain.']);
        }
    }
}
