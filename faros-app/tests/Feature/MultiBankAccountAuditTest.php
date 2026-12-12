<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Intake\StatementIntake;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use App\Services\WorkingCapital\CashEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Audit probes for existing behavior; no runtime fix or live SAP verification. */
class MultiBankAccountAuditTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $operator;

    private Company $company;

    private SapDataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        $this->operator = User::factory()->create();
        foreach ([[$this->admin, 'system_admin'], [$this->operator, 'finance_staff']] as [$user, $role]) {
            DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => Role::where('code', $role)->value('id')]);
        }
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'MULTIBANK_AUDIT_QA', 'company_name' => 'Synthetic multi bank audit']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->company->id, true, false);
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_MULTIBANK_AUDIT', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-contract-only']);
        Http::fake(function ($request) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            if ($path === 'Login') {
                return Http::response(['SessionId' => 'synthetic-multi-bank-audit']);
            }
            if ($path === 'Logout') {
                return Http::response('', 204);
            }
            $this->assertSame('GET', $request->method());
            $this->assertSame('ChartOfAccounts', $path);
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
            $rows = [];
            foreach (range(1, 5) as $i) {
                $code = 'QA_BANK_GL_'.$i;
                if (preg_match("/Code eq '([A-Za-z0-9_.-]+)'/", $query['$filter'] ?? '', $match) && $match[1] !== $code) {
                    continue;
                }
                $rows[] = ['Code' => $code, 'Name' => 'Synthetic bank GL '.$i, 'ActiveAccount' => 'tYES', 'CashAccount' => 'tYES', 'FrozenFor' => 'tNO', 'AcctCurrency' => 'IDR'];
            }

            return Http::response(['value' => $rows]);
        });
    }

    private function input(int $i): array
    {
        return ['company_id' => $this->company->id, 'environment' => 'Testing', 'sap_data_source_id' => $this->source->id, 'bank_code' => $i <= 3 ? 'QA_BCA' : 'QA_MANDIRI', 'account_number' => 'QA000000'.(1000 + $i), 'currency_code' => 'IDR', 'gl_account' => 'QA_BANK_GL_'.$i];
    }

    private function accounts(): array
    {
        return array_map(fn ($i) => app(StatementIntake::class)->account($this->admin, $this->input($i)), range(1, 5));
    }

    public function test_one_then_five_accounts_with_three_on_same_bank_save_under_active_global_source(): void
    {
        $this->actingAs($this->admin)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $context = session(GlobalSourceContext::KEY);
        foreach (range(1, 5) as $i) {
            $this->post('/intake/accounts', $this->input($i) + ['_source_revision' => $context['revision']])
                ->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('control_error');
            $this->assertSame($i, BankAccount::where('company_id', $this->company->id)->count());
        }
        $accounts = BankAccount::where('company_id', $this->company->id)->get();
        $this->assertCount(3, $accounts->where('bank_code', 'QA_BCA'));
        $this->assertCount(5, $accounts->pluck('gl_account')->unique());
        foreach ($accounts as $account) {
            $this->assertSame($account->id, app(CashEvidence::class)->account($account->id)->id);
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_permitted_upload_dropdown_lists_all_five_without_preselecting_one(): void
    {
        $accounts = $this->accounts();
        $response = $this->actingAs($this->operator)->get('/workspace/statements?mode=operational&tab=Upload%20Manual&company_id='.$this->company->id);
        $response->assertOk()->assertViewHas('uploadAccounts', fn ($rows) => $rows->pluck('id')->values()->all() === array_column($accounts, 'id'));
        $response->assertSee('<option value="">Pilih rekening bank</option>', false);
        foreach ($accounts as $account) {
            $response->assertDontSee($account->account_number);
        }
    }

    public function test_configuration_admin_sees_master_metadata_but_has_empty_upload_dropdown(): void
    {
        $this->accounts();
        $this->assertSame([], app(AccessControl::class)->companyIds($this->admin, 'bank.statement.upload'));
        $this->actingAs($this->admin)->get('/workspace/statements?mode=operational&tab=Upload%20Manual&company_id='.$this->company->id)
            ->assertOk()->assertViewHas('accounts', fn ($rows) => $rows->count() === 5)
            ->assertViewHas('uploadAccounts', fn ($rows) => $rows->isEmpty())
            ->assertSee('Tidak ada rekening aktif yang dapat diunggah pada sumber dan akses ini.')
            ->assertSee('type="submit" disabled>Upload &amp; Periksa', false);
    }

    public function test_inactive_account_is_removed_from_upload_options_without_deleting_master(): void
    {
        $accounts = $this->accounts();
        // Synthetic setup only: runtime deactivation endpoint is not implemented yet.
        $accounts[4]->update(['is_active' => false]);
        $this->actingAs($this->operator)->get('/workspace/statements?mode=operational&tab=Upload%20Manual')
            ->assertOk()->assertViewHas('uploadAccounts', fn ($rows) => $rows->count() === 4 && ! $rows->contains('id', $accounts[4]->id));
        $this->assertSame(5, BankAccount::where('company_id', $this->company->id)->count());
    }

    public function test_each_of_five_cutoffs_remains_missing_without_statement_evidence(): void
    {
        foreach ($this->accounts() as $account) {
            $cutoff = app(CashEvidence::class)->cutoff($account->id, '2026-11-16');
            $this->assertSame($account->id, $cutoff['account_id']);
            $this->assertSame('MISSING', $cutoff['quality']);
            $this->assertNull($cutoff['balance']);
        }
    }

    public function test_duplicate_identity_is_rejected_but_second_different_account_is_saved(): void
    {
        $this->actingAs($this->admin)->post('/intake/accounts', $this->input(1))->assertSessionMissing('control_error');
        $this->post('/intake/accounts', $this->input(1))->assertSessionHas('control_error');
        $this->post('/intake/accounts', $this->input(2))->assertSessionMissing('control_error')->assertSessionHasNoErrors();
        $this->assertSame(2, BankAccount::where('company_id', $this->company->id)->count());
    }

    public function test_wrong_global_namespace_and_stale_revision_cannot_save_account(): void
    {
        $this->actingAs($this->admin)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $context = session(GlobalSourceContext::KEY);
        $this->post('/intake/accounts', $this->input(1))->assertStatus(409);
        $this->post('/intake/accounts', array_replace($this->input(1), ['environment' => 'Production', '_source_revision' => $context['revision']]))->assertStatus(409);
        $this->assertSame(0, BankAccount::where('company_id', $this->company->id)->count());
        Http::assertNothingSent();
    }
}
