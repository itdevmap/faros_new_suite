<?php

namespace App\Services\Sap;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SapRegistry
{
    public function create(User $actor, array $input, #[\SensitiveParameter] ?array $credentials = null): SapDataSource
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        $input['credential_reference'] ??= 'SAP_'.strtoupper(str_replace('-', '', (string) Str::uuid()));
        $data = Validator::make($input, [
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
            'environment' => ['required', Rule::in([config('faros.data_partition')])],
            'company_db' => ['required', 'regex:/^[A-Za-z0-9_]{1,128}$/D', Rule::unique('sap_data_sources')->where('environment', $input['environment'] ?? '')],
            'base_url' => ['required', 'string', 'max:255'],
            'credential_reference' => ['required', 'regex:/^[A-Z][A-Z0-9_]{2,95}$/D', 'unique:sap_data_sources'],
        ])->validate();
        app(SapPolicy::class)->address($data['base_url']);

        return DB::transaction(function () use ($actor, $data, $credentials) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            Company::whereKey($data['company_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $source = SapDataSource::create($data + ['is_active' => true]);
            app(AuditTrailService::class)->append('sap', 'source.registered', 'sap_data_source', $source->id, $actor->id, $source->company_id, after: ['environment' => $source->environment, 'company_db' => $source->company_db, 'version' => 1]);

            if ($credentials !== null) {
                $this->credentials($actor, $source->id, $credentials['username'] ?? '', $credentials['password'] ?? '');
                $source->refresh();
            }

            return $source;
        }, 3);
    }

    public function credentials(User $actor, int $id, #[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        if ($username === '' || $password === '' || strlen($username) > 128 || strlen($password) > 1024) {
            throw new DomainException('SAP_CREDENTIAL_INPUT_INVALID');
        }
        DB::transaction(function () use ($actor, $id, $username, $password) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            $s = SapDataSource::whereKey($id)->where('environment', config('faros.data_partition'))->lockForUpdate()->firstOrFail();
            $credentials = compact('username', 'password') + ['verify_tls' => $s->credentials['verify_tls'] ?? true];
            $s->update(['credentials' => $credentials, 'version' => $s->version + 1, 'last_test_at' => null]);
            app(AuditTrailService::class)->append('sap', 'source.credentials_rotated', 'sap_data_source', $id, $actor->id, $s->company_id, after: ['version' => $s->version, 'changed_fields' => ['credentials']]);
        }, 3);
    }

    public function tls(User $actor, int $id, bool $verify): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        DB::transaction(function () use ($actor, $id, $verify) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            $s = SapDataSource::whereKey($id)->where('environment', config('faros.data_partition'))->lockForUpdate()->firstOrFail();
            if (! $verify && ! app(SapPolicy::class)->allowsUnverifiedTls($s->environment)) {
                throw new DomainException('SAP_TLS_TESTING_ONLY');
            }
            $credentials = $s->credentials;
            if (! isset($credentials['username'], $credentials['password'])) {
                throw new DomainException('SAP_CREDENTIALS_NOT_CONFIGURED');
            }
            if (($credentials['verify_tls'] ?? true) === $verify) {
                return;
            }
            $credentials['verify_tls'] = $verify;
            $s->update(['credentials' => $credentials, 'version' => $s->version + 1, 'last_test_at' => null]);
            app(AuditTrailService::class)->append('sap', 'source.tls_policy_changed', 'sap_data_source', $id, $actor->id, $s->company_id, after: [
                'version' => $s->version,
                'status' => $verify ? 'tls_verification_enabled' : 'tls_verification_disabled',
                'changed_fields' => ['verify_tls'],
            ]);
        }, 3);
    }

    public function active(User $actor, int $id, bool $active): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        DB::transaction(function () use ($actor, $id, $active) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            $s = SapDataSource::whereKey($id)->where('environment', config('faros.data_partition'))->lockForUpdate()->firstOrFail();
            if ($active) {
                app(SapPolicy::class)->assertEnvironment($s->environment);
            }
            $s->update(['is_active' => $active, 'version' => $s->version + 1, 'last_test_at' => null]);
            app(AuditTrailService::class)->append('sap', 'source.active_changed', 'sap_data_source', $id, $actor->id, $s->company_id, after: ['is_active' => $active, 'version' => $s->version]);
        }, 3);
    }

    public function test(User $actor, int $id): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        $s = SapDataSource::findOrFail($id);
        try {
            [$currency, $reason] = app(SapClient::class)->session($s, function (SapClient $client) use ($s): array {
                $response = $client->send($s, 'GET', '$metadata');
                if (! str_contains($response->body(), 'Edmx')) {
                    throw new DomainException('SAP_METADATA_INVALID');
                }

                try {
                    return [$client->localCurrency($s), null];
                } catch (DomainException $e) {
                    return [null, $e->getMessage()];
                }
            });
            DB::transaction(function () use ($s, $actor, $currency, $reason) {
                app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
                $current = SapDataSource::whereKey($s->id)->lockForUpdate()->firstOrFail();
                if ($current->version !== $s->version || ! $current->is_active || ! Company::whereKey($s->company_id)->where('is_active', true)->exists()) {
                    throw new DomainException('SAP_SOURCE_CHANGED');
                }
                if ($currency !== null) {
                    $this->recordLocalCurrency($actor, $current, $currency);
                } else {
                    app(AuditTrailService::class)->append('sap', 'source.local_currency_unavailable', 'sap_data_source', $s->id, $actor->id, $s->company_id, after: [
                        'version' => $s->version, 'reason_code' => $reason,
                    ]);
                }
                $current->update(['last_test_at' => now('UTC')]);
                app(AuditTrailService::class)->append('sap', 'source.connection_tested', 'sap_data_source', $s->id, $actor->id, $s->company_id, after: ['status' => 'metadata_read', 'version' => $s->version]);
            }, 3);
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('sap', 'source.connection_failed', 'sap_data_source', $id, $actor->id, $s->company_id, after: ['reason_code' => $e->getMessage()]);
            throw $e;
        }
    }

    public function readLocalCurrency(User $actor, SapDataSource $source): string
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        $currency = app(SapClient::class)->session($source, fn (SapClient $client) => $client->localCurrency($source));

        return DB::transaction(function () use ($actor, $source, $currency) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            app(SapBankGl::class)->assertSourceCurrent($source);
            $this->recordLocalCurrency($actor, $source, $currency);

            return $currency;
        }, 3);
    }
    private function recordLocalCurrency(User $actor, SapDataSource $source, string $currency): void
    {
        $resolver = app(SapLocalCurrency::class);
        $resolver->forget($source);
        $previous = $resolver->resolve($source);
        if ($previous !== null && $previous !== $currency) {
            throw new DomainException('SAP_LOCAL_CURRENCY_CONFLICT');
        }
        if ($resolver->verified($source) === $currency) {
            return;
        }

        app(AuditTrailService::class)->append('sap', 'source.local_currency_read', 'sap_data_source', $source->id, $actor->id, $source->company_id, after: [
            'version' => $source->version, 'label' => $currency,
        ]);
        $resolver->forget($source);
    }
}
