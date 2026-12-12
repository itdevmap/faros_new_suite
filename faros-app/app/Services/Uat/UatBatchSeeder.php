<?php

namespace App\Services\Uat;

use App\Models\FarosUatBatch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\StatementIntake;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;

final class UatBatchSeeder
{
    public function __construct(private UatRuntime $runtime) {}

    public function create(): FarosUatBatch
    {
        return $this->runtime->exclusive(fn () => $this->createInitial());
    }

    public function createInitial(): FarosUatBatch
    {
        $this->runtime->guard();
        if (FarosUatBatch::where('state', '<>', 'cleaned')->exists()) {
            throw new LogicException('An E2E batch already exists. Use list, cleanup or reset.');
        }

        $id = (string) Str::uuid();
        $suffix = strtoupper(substr(str_replace('-', '', $id), 0, 10));
        $period = now('UTC')->startOfMonth()->subMonth();
        $password = Str::random(24).'-9Aa';
        $batch = DB::transaction(function () use ($id, $suffix, $period, $password) {
            $batch = FarosUatBatch::create([
                'id' => $id, 'code' => 'FAROS-E2E-'.$suffix, 'state' => 'preparing',
                'period_start' => $period, 'cutoff' => $period->copy()->endOfMonth(),
            ]);
            $bootstrap = $this->actor('bootstrap', $suffix, Str::random(50), ['system_admin']);
            $provider = $this->actor('provider', $suffix, Str::random(50), ['system_admin', 'finance_supervisor']);
            $actors = ['bootstrap' => $bootstrap->id, 'provider' => $provider->id];
            $admin = app(SecurityAdministration::class);
            $company = $admin->company($bootstrap, ['company_code' => 'E2E_'.$suffix, 'company_name' => 'TEST DATA '.$batch->code]);
            $admin->grantCompany($bootstrap, $provider->id, $company->id, true, false);
            foreach ([
                'maker' => ['finance_staff', 'accounting_staff'],
                'reviewer' => ['finance_supervisor'],
                'approver' => ['finance_accounting_manager'],
            ] as $stage => $roles) {
                $actor = $this->actor($stage, $suffix, $password, $roles);
                $admin->grantCompany($bootstrap, $actor->id, $company->id, true, $stage === 'approver');
                $actors[$stage] = $actor->id;
            }
            $bankId = DB::table('banks')->insertGetId([
                'code' => 'E2B'.$suffix, 'name' => 'Bank UAT '.$suffix, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $source = app(SapRegistry::class)->create($bootstrap, [
                'company_id' => $company->id, 'company_db' => 'E2E_'.$suffix, 'environment' => 'Testing',
                'base_url' => 'https://faros-e2e.invalid:50000/b1s/v2',
            ], ['username' => 'synthetic-read', 'password' => Str::random(28)]);
            $batch->update(['actors' => $actors, 'company_id' => $company->id, 'bank_id' => $bankId, 'source_id' => $source->id]);
            app(AuditTrailService::class)->append('uat', 'uat.batch_created', 'faros_uat_batch', $batch->id, $bootstrap->id, $company->id,
                after: ['environment' => 'Testing', 'status' => 'preparing', 'entity_ids' => [$batch->code]]);

            return $batch;
        });

        try {
            $this->runtime->selectStorage($batch);
            $source = SapDataSource::findOrFail($batch->source_id);
            $bootstrap = User::findOrFail($batch->actors['provider']);
            $bankCode = DB::table('banks')->where('id', $batch->bank_id)->value('code');
            $dataset = new UatDataset($batch);
            $this->publish($batch, $bootstrap, $source, $dataset->objects($bankCode));
            $account = DB::table('bank_accounts')->where('company_id', $batch->company_id)->where('sap_data_source_id', $batch->source_id)->sole();
            $unmapped = app(StatementIntake::class)->account($bootstrap, [
                'company_id' => $batch->company_id, 'environment' => 'Testing', 'bank_id' => $batch->bank_id,
                'account_number' => '0012340000', 'currency_code' => 'IDR',
            ]);
            File::ensureDirectoryExists($this->runtime->root($batch).'/input');
            $path = $this->runtime->root($batch).'/input/statement.csv';
            File::put($path, $dataset->statement());
            $maker = User::findOrFail($batch->actors['maker']);
            $import = app(StatementIntake::class)->upload($maker, $account->id, $path, $batch->code.'-statement.csv');
            $emails = [];
            foreach ($batch->actors as $role => $userId) {
                if (in_array($role, ['maker', 'reviewer', 'approver'], true)) {
                    $emails[$role] = User::whereKey($userId)->value('email');
                }
            }
            File::put($this->loginPath($batch), json_encode([
                'batch' => $batch->code, 'users' => $emails, 'password' => $password,
                'source_id' => $batch->source_id, 'account_id' => $account->id, 'unmapped_account_id' => $unmapped->id,
                'cutoff' => $batch->cutoff->toDateString(), 'import_id' => $import->id,
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            app(AuditTrailService::class)->append('uat', 'uat.batch_ready', 'faros_uat_batch', $batch->id, $bootstrap->id, $batch->company_id,
                after: ['environment' => 'Testing', 'status' => 'active', 'source_id' => $batch->source_id]);
            $batch->update(['state' => 'active']);
        } finally {
            User::whereIn('id', [$batch->actors['bootstrap'], $batch->actors['provider']])->update(['is_active' => false]);
        }

        return $batch->fresh();
    }

    public function refresh(FarosUatBatch $batch, string $variant): void
    {
        $this->runtime->exclusive(function () use ($batch, $variant) {
            if ($batch->fresh()->state !== 'active' || ! in_array($variant, ['closed', 'failed', 'invalid'], true)) {
                throw new LogicException('Use an active batch and variant closed, failed or invalid.');
            }
            $this->runtime->selectStorage($batch);
            $bootstrap = User::findOrFail($batch->actors['provider']);
            $bootstrap->update(['is_active' => true]);
            try {
                $source = SapDataSource::findOrFail($batch->source_id);
                $bankCode = DB::table('banks')->where('id', $batch->bank_id)->value('code');
                $objects = (new UatDataset($batch))->objects($bankCode, advance: $variant === 'closed');
                $this->publish($batch, $bootstrap, $source, $objects, fail: $variant === 'failed', invalid: $variant === 'invalid');
            } finally {
                $bootstrap->update(['is_active' => false]);
            }
        });
    }

    public function loginPath(FarosUatBatch $batch): string
    {
        return $this->runtime->root($batch).'/login-private.json';
    }

    private function actor(string $stage, string $suffix, #[\SensitiveParameter] string $password, array $roles): User
    {
        $actor = User::create(['name' => 'UAT '.$stage.' '.$suffix,
            'email' => strtolower($stage.'.'.$suffix).'@faros-e2e.invalid', 'password' => Hash::make($password), 'is_active' => true]);
        foreach ($roles as $code) {
            $default = config('security.roles')[$code];
            $role = Role::firstOrCreate(['code' => $code], ['label' => $default['label'], 'is_system' => true, 'is_active' => true]);
            if ($role->wasRecentlyCreated) {
                foreach ($default['permissions'] as $permission) {
                    $item = Permission::firstOrCreate(['code' => $permission], [
                        'label' => $permission, 'is_global' => config('security.permissions')[$permission],
                    ]);
                    $role->permissions()->attach($item->id);
                }
            }
            DB::table('user_roles')->insert(['user_id' => $actor->id, 'role_id' => $role->id]);
        }

        return $actor;
    }

    private function publish(FarosUatBatch $batch, User $bootstrap, SapDataSource $source, array $objects, bool $fail = false, bool $invalid = false): void
    {
        $previous = Http::getFacadeRoot();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($objects, $fail, $invalid) {
            $url = parse_url($request->url());
            if (($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'faros-e2e.invalid'
                || ($url['port'] ?? 0) !== 50000 || ! str_starts_with($url['path'] ?? '', '/b1s/v2/')) {
                throw new DomainException('SAP_UAT_DESTINATION_REFUSED');
            }
            $resource = basename($url['path']);
            if ($request->method() === 'POST' && in_array($resource, ['Login', 'Logout'], true)) {
                return $resource === 'Login' ? Http::response(['SessionId' => 'synthetic-test-session']) : Http::response('', 204);
            }
            if ($request->method() !== 'GET') {
                throw new DomainException('SAP_UAT_WRITE_REFUSED');
            }
            if ($resource === '$metadata') {
                return Http::response('<edmx:Edmx xmlns:edmx="http://docs.oasis-open.org/odata/ns/edmx"><edmx:DataServices/></edmx:Edmx>');
            }
            if (! array_key_exists($resource, $objects)) {
                throw new DomainException('SAP_UAT_RESOURCE_REFUSED');
            }
            if ($fail && $resource === 'ChartOfAccounts') {
                return Http::response(['error' => ['code' => 'UAT_UNAVAILABLE']], 503);
            }
            if ($invalid && $resource === 'ChartOfAccounts') {
                return Http::response(['value' => [['Name' => 'Missing mandatory CoA code']]]);
            }
            parse_str($url['query'] ?? '', $query);
            $rows = $objects[$resource];
            if (isset($query['$top']) && ! isset($query['$skip'])) {
                $rows = array_slice($rows, 0, (int) $query['$top']);
            } elseif (isset($query['$skip'])) {
                $rows = array_slice($rows, (int) $query['$skip'], (int) ($query['$top'] ?? count($rows)));
            }

            return Http::response(['value' => $rows]);
        });
        try {
            if (! $source->last_test_at) {
                app(SapRegistry::class)->test($bootstrap, $source->id);
            }
            $run = app(SapSync::class)->request($bootstrap, $source->id, [
                'period_start' => $batch->period_start->toDateString(),
                'period_end' => $batch->cutoff->toDateString(), 'objects' => array_keys($objects), 'request_key' => (string) Str::uuid(),
            ])->refresh();
            if ($fail || $invalid) {
                if ($run->status !== 'failed' || SapSnapshot::where('sap_sync_run_id', $run->id)->exists()) {
                    throw new LogicException('Expected a rejected synthetic provider response without snapshot publication.');
                }

                return;
            }
            if ($run->status !== 'completed') {
                throw new DomainException($run->error_code ?? 'UAT_SOURCE_PUBLICATION_FAILED');
            }
        } finally {
            Http::swap($previous);
        }
    }
}
