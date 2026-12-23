<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Additive account identity preparation; never manufactures identifiers for existing users. */
class UserNik
{
    public function ready(): bool
    {
        return Schema::hasColumn('users', 'nik');
    }

    public function assign(User $actor, int $userId, #[\SensitiveParameter] array $input): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.users');
        if (! $this->ready()) {
            throw ValidationException::withMessages(['nik' => 'Kolom NIK belum tersedia. Terapkan migrasi NIK terlebih dahulu.']);
        }
        if (is_string($input['nik'] ?? null)) {
            $input['nik'] = trim($input['nik']);
        }
        // Exact NIK format awaits the user's employee/national-ID definition.
        $data = Validator::make($input, ['nik' => ['required', 'string', 'max:64', 'not_regex:/[\x00-\x1F\x7F]/', Rule::unique('users', 'nik')->ignore($userId)]])->validate();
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
