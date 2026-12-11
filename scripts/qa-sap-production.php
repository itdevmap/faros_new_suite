<?php
if (PHP_SAPI !== 'cli' || !app()->environment('testing') || config('sap.production_enabled') !== true) throw new RuntimeException('OWNED_ENABLED_TESTING_ONLY');
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
    public function seed(string $password): array
    {
        $qa = require __DIR__.'/qa-sap-source-picker.php';
        $fixture = $qa->seed($password);
        app(App\Services\Sap\SapRegistry::class)->tls(App\Models\User::findOrFail($fixture['admin_id']), $fixture['production_id'], false);
        app(App\Services\Sap\SapRegistry::class)->active(App\Models\User::findOrFail($fixture['admin_id']), $fixture['production_id'], true);
        return $fixture;
    }

    public function verifyConnection(array $fixture): bool
    {
        $source = App\Models\SapDataSource::findOrFail($fixture['production_id']);
        $company = App\Models\Company::findOrFail($source->company_id);
        if (!in_array($source->company_id,$fixture['company_ids'],true) || !str_starts_with($company->company_code,'QAF_PICKER_')) throw new RuntimeException('OWNED_FIXTURE_REQUIRED');
        Illuminate\Support\Facades\Http::preventStrayRequests();
        config(['sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);
        Illuminate\Support\Facades\Http::fake(function ($r) {
            if (str_ends_with($r->url(),'/Login')) return Illuminate\Support\Facades\Http::response(['SessionId'=>'synthetic-production-browser']);
            if (str_ends_with($r->url(),'/Logout')) return Illuminate\Support\Facades\Http::response('',204);
            if (str_ends_with($r->url(),'/$metadata')) return Illuminate\Support\Facades\Http::response('<edmx:Edmx/>');
            throw new RuntimeException('UNEXPECTED_FIXTURE_REQUEST');
        });
        app(App\Services\Sap\SapRegistry::class)->test(App\Models\User::findOrFail($fixture['admin_id']), $source->id);
        return $source->fresh()->last_test_at !== null;
    }
};
