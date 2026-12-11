<?php
if (PHP_SAPI !== 'cli' || !app()->environment('testing')) throw new RuntimeException('OWNED_TESTING_ONLY');
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
    public function seed(string $password): array
    {
        app(App\Services\SecurityCatalog::class)->install();
        return Illuminate\Support\Facades\DB::transaction(function () use ($password) {
            $admin=App\Models\User::factory()->create(['password'=>$password]);
            Illuminate\Support\Facades\DB::table('user_roles')->insert(['user_id'=>$admin->id,'role_id'=>App\Models\Role::where('code','system_admin')->value('id')]);
            $code='QAF_PICKER_'.strtoupper(bin2hex(random_bytes(4)));
            $company=app(App\Services\SecurityAdministration::class)->company($admin,['company_code'=>$code,'company_name'=>'Synthetic SAP configuration picker']);
            $sources=[];
            foreach(['Testing','Production'] as $environment){
                $sources[$environment]=app(App\Services\Sap\SapRegistry::class)->create($admin,['company_id'=>$company->id,'environment'=>$environment,'company_db'=>$code,'base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-source-picker']);
            }
            // Scope the browser identity to its owned company; the shared testing DB
            // contains >100 retired sources, beyond the admin picker's existing limit.
            $viewer=App\Models\User::factory()->create(['password'=>$password]);
            Illuminate\Support\Facades\DB::table('user_roles')->insert(['user_id'=>$viewer->id,'role_id'=>App\Models\Role::where('code','finance_supervisor')->value('id')]);
            app(App\Services\SecurityAdministration::class)->grantCompany($admin,$viewer->id,$company->id,true,false);
            return ['admin_id'=>$admin->id,'actor_ids'=>[$admin->id,$viewer->id],'company_ids'=>[$company->id],'source_ids'=>array_map(fn($s)=>$s->id,array_values($sources)),'account_ids'=>[],
                'testing_id'=>$sources['Testing']->id,'production_id'=>$sources['Production']->id,'user'=>['id'=>$viewer->id,'email'=>$viewer->email]];
        });
    }
};
