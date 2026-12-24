<?php

namespace Tests\Feature;

use App\Services\AccessControl;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class MenuCapabilitiesTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_batch_matches_fresh_permission_checks_and_never_caches_revoked_grants(): void
    {
        $this->financeFixture();
        $access = app(AccessControl::class);
        $codes = ['admin.companies', 'bank.statement.view', 'bank.match.view', 'ar.view', 'ap.view', 'ar.approve'];
        $queries = 0;
        $count = false;
        DB::listen(function () use (&$queries, &$count) {
            if ($count) {
                $queries++;
            }
        });
        foreach ([$this->admin, $this->maker, $this->approver] as $user) {
            $queries = 0;
            $count = true;
            $batch = $access->menuCapabilities($user, $codes);
            $count = false;
            $this->assertSame(2, $queries);
            foreach ($codes as $code) {
                $this->assertSame($access->allows($user, $code), $batch[$code]['global']);
                $this->assertEqualsCanonicalizing($access->companyIds($user, $code), $batch[$code]['companies']);
            }
        }
        DB::table('user_company_access')->where('user_id', $this->maker->id)->update(['can_view' => false]);
        $this->assertSame([], $access->menuCapabilities($this->maker, $codes)['ar.view']['companies']);
        $this->assertFalse($access->allows($this->maker, 'ar.view', $this->company->id));
        DB::table('users')->where('id', $this->admin->id)->update(['is_active' => false]);
        $this->assertFalse($access->menuCapabilities($this->admin, $codes)['admin.companies']['global']);
    }
}
