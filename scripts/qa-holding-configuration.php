<?php
// Synthetic, separately guarded Testing identities only; never choose a real holding.
if (PHP_SAPI!=='cli'||!app()->environment('testing')) throw new RuntimeException('TESTING_ONLY');
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
    public function seed(string $password): array
    {
        app(App\Services\SecurityCatalog::class)->install();
        $admin=App\Models\User::factory()->create(['name'=>'QA Holding Administrator','password'=>$password]);
        $operator=App\Models\User::factory()->create(['name'=>'QA Holding Operator','password'=>$password]);
        foreach ([[$admin,'system_admin'],[$operator,'system_admin'],[$operator,'finance_staff']] as [$user,$role]) {
            Illuminate\Support\Facades\DB::table('user_roles')->insert(['user_id'=>$user->id,'role_id'=>App\Models\Role::where('code',$role)->value('id')]);
        }
        $prefix='QAF_HOLD_'.strtoupper(bin2hex(random_bytes(3)));$ids=[];
        for ($i=1;$i<=13;$i++) {
            $company=app(App\Services\SecurityAdministration::class)->company($admin,['company_code'=>$prefix.'_'.str_pad($i,2,'0',STR_PAD_LEFT),'company_name'=>'Synthetic holding setup '.str_pad($i,2,'0',STR_PAD_LEFT)]);
            app(App\Services\SecurityAdministration::class)->grantCompany($admin,$operator->id,$company->id,true,false);$ids[]=$company->id;
        }
        return ['actor_ids'=>[$admin->id,$operator->id],'admin_id'=>$admin->id,'operator'=>['id'=>$operator->id,'email'=>$operator->email],'company_ids'=>$ids,'prefix'=>$prefix];
    }

    public function retire(array $fixture): bool
    {
        foreach ($fixture['company_ids'] as $id) if (!str_starts_with(App\Models\Company::findOrFail($id)->company_code,'QAF_HOLD_')) throw new RuntimeException('OWNED_QA_ONLY');
        return Illuminate\Support\Facades\DB::transaction(function () use ($fixture) {
            App\Models\Company::whereIn('id',$fixture['company_ids'])->update(['is_active'=>false]);
            Illuminate\Support\Facades\DB::table('user_roles')->whereIn('user_id',$fixture['actor_ids'])->delete();
            Illuminate\Support\Facades\DB::table('user_company_access')->whereIn('user_id',$fixture['actor_ids'])->update(['can_view'=>false,'can_approve'=>false]);
            Illuminate\Support\Facades\DB::table('sessions')->whereIn('user_id',$fixture['actor_ids'])->delete();
            App\Models\User::whereIn('id',$fixture['actor_ids'])->update(['is_active'=>false]);
            app(App\Services\AuditTrailService::class)->append('qa','qa.holding_configuration_retired','company',$fixture['company_ids'][0],actorId:$fixture['admin_id'],after:['reason_code'=>'OWNED_SYNTHETIC_QA_RETIRED','counts'=>['companies'=>13,'actors'=>2]]);
            return true;
        });
    }
};
