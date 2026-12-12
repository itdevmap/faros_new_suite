<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\Role;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\SecurityCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class SapAccountDiscoveryConcurrencyTest extends TestCase
{
    public function test_overlapping_processes_create_one_master_for_the_same_published_snapshot(): void
    {
        $schema = config('database.connections.mysql.database');
        $this->assertSame($schema, DB::selectOne('SELECT DATABASE() AS name')->name);
        Queue::fake();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $actor = User::factory()->create();
        $company = $bank = $source = null;
        $children = [];
        try {
            $company = Company::create(['company_code' => 'RACE_'.$suffix, 'company_name' => 'Synthetic CoA concurrency', 'is_active' => true]);
            $bank = Bank::create(['code' => 'QB'.$suffix, 'name' => 'Synthetic CoA concurrency '.$suffix, 'is_active' => true]);
            foreach (Role::whereIn('code', ['system_admin', 'finance_supervisor'])->pluck('id') as $roleId) {
                DB::table('user_roles')->insert(['user_id' => $actor->id, 'role_id' => $roleId]);
            }
            DB::table('user_company_access')->insert(['user_id' => $actor->id, 'company_id' => $company->id, 'can_view' => true, 'can_approve' => false]);
            config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
            $source = app(SapRegistry::class)->create($actor, [
                'company_id' => $company->id, 'environment' => 'Testing', 'company_db' => 'RACE_'.$suffix, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
            ], ['username' => 'synthetic', 'password' => 'synthetic-test-password']);
            $source->update(['last_test_at' => now()]);
            Http::fake([
                '*/Login' => Http::response(['SessionId' => 'synthetic-coa-race']),
                '*/Logout' => Http::response('', 204),
                '*/ChartOfAccounts?*' => Http::response(['value' => [[
                    'Code' => 'GL_RACE', 'Name' => $bank->code.' 0122588341', 'ActiveAccount' => 'tYES',
                    'CashAccount' => 'tYES', 'FrozenFor' => 'tNO', 'AcctCurrency' => 'IDR',
                ]]]),
            ]);
            $sync = app(SapSync::class);
            $run = $sync->request($actor, $source->id, [
                'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'objects' => ['ChartOfAccounts'], 'request_key' => (string) Str::uuid(),
            ]);
            $sync->execute($run->id);
            $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
            $code = <<<'PHP'
                <?php
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                App\Services\TestDatabaseGuard::assertSafe($app->environment(), config('database.connections.mysql'), $app->configurationIsCached());
                config(['faros.data_partition' => 'Testing']);
                Illuminate\Support\Facades\Http::preventStrayRequests();
                $actor = App\Models\User::findOrFail(getenv('FAROS_RACE_ACTOR'));
                $source = App\Models\SapDataSource::findOrFail(getenv('FAROS_RACE_SOURCE'));
                echo "ready\n"; flush();
                $result = app(App\Services\Sap\SapAccountDiscovery::class)->run($actor, $source, false);
                echo json_encode($result['counts'], JSON_THROW_ON_ERROR);
                PHP;
            DB::beginTransaction();
            DB::table('users')->where('id', $actor->id)->lockForUpdate()->first();
            for ($i = 0; $i < 2; $i++) {
                $child = new Process([PHP_BINARY], base_path(), [
                    'APP_ENV' => 'testing', 'DB_DATABASE' => $schema, 'FAROS_RACE_ACTOR' => (string) $actor->id, 'FAROS_RACE_SOURCE' => (string) $source->id,
                ]);
                $children[] = $child;
                $child->setInput($code)->setTimeout(45);
                $child->start();
                $this->assertTrue($child->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            }
            DB::commit();

            $outcomes = [];
            foreach ($children as $child) {
                $child->wait();
                $this->assertTrue($child->isSuccessful(), 'Concurrent discovery subprocess failed.');
                $outcomes[] = json_decode(trim(substr($child->getOutput(), strlen("ready\n"))), true, flags: JSON_THROW_ON_ERROR);
            }
            $this->assertSame(1, array_sum(array_column($outcomes, 'created')));
            $this->assertSame(1, array_sum(array_column($outcomes, 'existing')));
            $this->assertSame('GL_RACE', BankAccount::where('company_id', $company->id)->sole()->gl_account);
            $this->assertSame($snapshot->content_hash, $snapshot->fresh()->content_hash);
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($children as $child) {
                if ($child->isRunning()) {
                    $child->stop(1);
                }
            }
            if ($company) {
                BankAccount::where('company_id', $company->id)->delete();
                $company->update(['is_active' => false]);
            }
            $source?->update(['is_active' => false]);
            $bank?->delete();
            DB::table('user_roles')->where('user_id', $actor->id)->delete();
            DB::table('user_company_access')->where('user_id', $actor->id)->delete();
            $actor->update(['is_active' => false]);
        }
    }
}
