<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\StatementIntake;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Sap\SapBankGl;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SapBankGlTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private $source;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'BANK_COA_QA', 'company_name' => 'Synthetic Bank GL QA']);
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_BANK_COA', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-bank-secret']);
    }

    private function row(array $overrides = []): array
    {
        return array_replace(['Code' => '_SYS_BANK1', 'FormatCode' => '110101', 'Name' => 'Synthetic Bank <safe>', 'ActiveAccount' => 'tYES', 'CashAccount' => 'tYES', 'FrozenFor' => 'tNO', 'AcctCurrency' => 'IDR'], $overrides);
    }

    private function input(): array
    {
        return ['company_id' => $this->company->id, 'environment' => 'Testing', 'sap_data_source_id' => $this->source->id, 'currency_code' => 'IDR'];
    }

    private function accountInput(): array
    {
        return $this->input() + ['bank_code' => 'QA_BANK', 'account_number' => 'QA00012345', 'gl_account' => '_SYS_BANK1'];
    }

    private function fake(?array $rows = null, ?callable $modify = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $rows ??= [$this->row()];
        Http::fake(function ($request) use ($rows, $modify) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            if ($path === 'Login') {
                return Http::response(['SessionId' => 'synthetic-bank-gl-session']);
            }
            if ($path === 'Logout') {
                return Http::response('', 204);
            }
            $this->assertSame('ChartOfAccounts', $path);
            $this->assertSame('GET', $request->method());
            $data = ['value' => $rows];
            if ($modify) {
                $data = $modify($request, $data);
            }

            return Http::response($data);
        });
    }

    public function test_catalog_uses_real_service_layer_fields_paginates_and_returns_only_bank_master_fields(): void
    {
        $this->fake(modify: function ($request, $data) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);
            $this->assertSame('Code,Name,FormatCode,ActiveAccount,CashAccount,FrozenFor,AcctCurrency', $q['$select']);
            if (! isset($q['$skip'])) {
                $data['@odata.nextLink'] = 'ChartOfAccounts?$skip=1';
            } else {
                $data['value'] = [$this->row(['Code' => 'BANK2', 'AcctCurrency' => '##'])];
            }

            return $data;
        });
        $response = $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', $this->input())->assertOk()->assertJsonCount(2, 'accounts')->assertJsonPath('accounts.0.code', '_SYS_BANK1')->assertJsonPath('accounts.0.display_code', '110101')->assertJsonPath('accounts.1.currency', '##');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertDontSee('synthetic-bank-secret')->assertDontSee('Balance');
        Http::assertSentCount(4);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->get('/workspace/statements?mode=operational&tab=Upload%20Manual')->assertOk()->assertDontSee('data-bank-account-form', false);
        \App\Models\Bank::create(['code' => 'GL_QA', 'name' => 'Synthetic GL bank', 'is_active' => true]);
        $this->get('/workspace/master-data?tab=Rekening%20Bank')->assertOk()->assertSee('Bank GL dari SAP')->assertSee('data-bank-account-form', false)->assertSee('Pilih sumber SAP terlebih dahulu');
    }

    public function test_saving_verifies_actual_internal_code_and_keeps_private_account_encrypted(): void
    {
        $this->fake(modify: function ($request, $data) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);
            $this->assertStringContainsString("Code eq '_SYS_BANK1'", $q['$filter']);

            return $data;
        });
        $this->actingAs($this->admin)->post('/intake/accounts', $this->accountInput())->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status');
        $account = BankAccount::where('company_id', $this->company->id)->sole();
        $this->assertSame('_SYS_BANK1', $account->gl_account);
        $this->assertEquals($this->source->id, $account->sap_data_source_id);
        $this->assertStringNotContainsString('QA00012345', $account->getRawOriginal('account_number'));
        $this->assertDatabaseHas('audit_events', ['action' => 'bank_gl.validated', 'entity_id' => (string) $account->id]);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertSentCount(3);
    }

    public function test_card_mapping_is_optional_and_checks_gl_currency_when_added(): void
    {
        DB::table('user_company_access')->insert(['user_id' => $this->admin->id, 'company_id' => $this->company->id, 'can_view' => true, 'can_approve' => false]);
        $bank = \App\Models\Bank::create(['code' => 'CC_GL_QA', 'name' => 'Synthetic card GL', 'is_active' => true]);
        $fields = ['company_id' => $this->company->id, 'bank_id' => $bank->id, 'card_name' => 'Synthetic card', 'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true];
        $this->actingAs($this->admin)->post(route('master.card'), $fields)->assertRedirect();
        $card = \App\Models\CreditCardAccount::where('company_id', $this->company->id)->sole();
        $this->assertNull($card->gl_account);
        $this->assertNull($card->sap_data_source_id);
        Http::assertNothingSent();

        $this->fake([$this->row(['AcctCurrency' => 'USD'])]);
        $url = route('master.card', [$card->id]);
        $input = $fields + ['sap_data_source_id' => $this->source->id, 'gl_account' => '_SYS_BANK1', 'version' => $card->version];
        $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('gl_account');
        $this->assertNull($card->fresh()->gl_account);

        $this->fake([$this->row()]);
        $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('_SYS_BANK1', $card->fresh()->gl_account);
        $this->assertSame($this->source->id, $card->fresh()->sap_data_source_id);
        $this->postJson($url, $input)->assertConflict();
    }

    public function test_title_noncash_frozen_wrong_currency_and_forged_codes_cannot_be_saved(): void
    {
        foreach ([['ActiveAccount' => 'tNO'], ['CashAccount' => 'tNO'], ['FrozenFor' => 'tYES'], ['AcctCurrency' => 'USD'], ['Code' => 'OTHER']] as $invalid) {
            $this->fake([$this->row($invalid)]);
            $this->actingAs($this->admin)->post('/intake/accounts', $this->accountInput())->assertRedirect()->assertSessionHas('control_error');
            $this->assertSame(0, BankAccount::where('company_id', $this->company->id)->count());
        }
    }

    public function test_namespace_permission_auth_and_csrf_denials_send_no_sap_requests(): void
    {
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertUnauthorized();
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->postJson('/intake/sap-bank-gl', $this->input())->assertForbidden();
        try {
            app(SapBankGl::class)->catalog($viewer, $this->company->id, 'Testing', $this->source->id, 'IDR');
            $this->fail('Service permission bypass.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $other = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'OTHER_GL_QA', 'company_name' => 'Synthetic other company']);
        foreach ([['company_id' => $other->id], ['environment' => 'Production']] as $wrong) {
            $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', array_replace($this->input(), $wrong))->assertStatus(isset($wrong['environment']) ? 409 : 422);
        }
        $this->source->update(['is_active' => false]);
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertUnprocessable();
        $this->app->instance('env', 'local');
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertStatus(419);
        Http::assertNothingSent();
    }

    public function test_source_change_during_sap_read_cannot_commit_bank_mapping(): void
    {
        $this->fake(modify: function ($request, $data) {
            $this->source->increment('version');

            return $data;
        });
        $this->actingAs($this->admin)->post('/intake/accounts', $this->accountInput())->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(0, BankAccount::where('company_id', $this->company->id)->count());
    }

    public function test_unmapped_accounts_work_but_partial_mapping_and_injection_do_not(): void
    {
        $input = $this->accountInput();
        foreach (['gl_account', 'sap_data_source_id'] as $missing) {
            $partial = $input;
            unset($partial[$missing]);
            $this->actingAs($this->admin)->post('/intake/accounts', $partial)->assertRedirect()->assertSessionHas('control_error');
        }
        $this->post('/intake/accounts', array_replace($input, ['gl_account' => "X' or true"]))->assertSessionHasErrors('gl_account');
        unset($input['gl_account'], $input['sap_data_source_id']);
        $account = app(StatementIntake::class)->account($this->admin, $input);
        $this->assertNull($account->gl_account);
        $this->assertNull($account->sap_data_source_id);
        Http::assertNothingSent();
    }

    public function test_empty_duplicate_and_unsafe_pagination_are_distinct_from_successful_choices(): void
    {
        $this->fake([]);
        $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', $this->input())->assertOk()->assertJsonCount(0, 'accounts');
        $this->fake([$this->row(), $this->row()]);
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertUnprocessable();
        $this->fake(modify: fn ($request, $data) => $data + ['@odata.nextLink' => 'https://other.invalid/b1s/v2/ChartOfAccounts?$skip=1']);
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertUnprocessable();
        Http::assertSentCount(3);
    }

    public function test_transport_errors_are_sanitized_and_catalog_can_retry(): void
    {
        Http::fake(fn () => throw new ConnectionException('synthetic-private-detail', 0, new ConnectException('cURL error 60: synthetic-private-detail', new Request('POST', 'https://erp.example.invalid/Login'))));
        $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', $this->input())->assertUnprocessable()->assertDontSee('synthetic-private-detail')->assertDontSee('synthetic-bank-secret');
        $this->fake();
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertOk()->assertJsonCount(1, 'accounts');
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_bank_admin_without_sap_setup_permission_cannot_use_stored_sap_credentials(): void
    {
        $permission = DB::table('permissions')->where('code', 'sap.connection.manage')->value('id');
        DB::table('role_permissions')->where('permission_id', $permission)->where('role_id', Role::where('code', 'system_admin')->value('id'))->delete();
        $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', $this->input())->assertForbidden();
        $this->post('/intake/accounts', $this->accountInput())->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_malformed_or_incomplete_catalog_never_returns_partial_choices(): void
    {
        $invalid = $this->row();
        unset($invalid['AcctCurrency']);
        $this->fake([$this->row(), $invalid]);
        $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', $this->input())->assertUnprocessable()->assertJsonMissingPath('accounts');
        config(['sap.max_pages' => 1]);
        $this->fake(modify: fn ($request, $data) => $data + ['@odata.nextLink' => 'ChartOfAccounts?$skip=1']);
        $this->postJson('/intake/sap-bank-gl', $this->input())->assertUnprocessable()->assertJsonMissingPath('accounts');
    }

    public function test_selected_sap_gl_works_with_actual_acctcurrency_in_bank_reconciliation(): void
    {
        config(['sap.local_currencies.'.$this->source->id => 'IDR']);
        $account = new BankAccount(['gl_account' => '_SYS_BANK1', 'currency_code' => 'IDR']);
        $e = ['snapshot' => new \App\Models\SapSnapshot(['period_start' => '2026-10-01', 'period_end' => '2026-10-31']), 'source' => $this->source, 'objects' => ['ChartOfAccounts' => [$this->row()], 'JournalEntries' => [['JdtNum' => 1, 'ReferenceDate' => '2026-10-30', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => '_SYS_BANK1', 'Debit' => '100', 'Credit' => '0']]]]]];
        $bank = app(BankReconciliation::class);
        $e['snapshot'] = new \App\Models\SapSnapshot(['company_id' => $this->source->company_id, 'sap_data_source_id' => $this->source->id, 'company_db' => $this->source->company_db, 'environment' => $this->source->environment, 'period_start' => '2026-10-01', 'period_end' => '2026-10-31']);
        $this->assertSame('100.0000', $bank->lines($e, $account, '2026-10-31')['1:0']['amount']);
        $e['objects']['ChartOfAccounts'][0]['AcctCurrency'] = '##';
        $this->assertSame('100.0000', $bank->lines($e, $account, '2026-10-31')['1:0']['amount']);
        $e['objects']['JournalEntries'][0]['JournalEntryLines'][0]['FCCurrency'] = 'USD';
        try {
            $bank->lines($e, $account, '2026-10-31');
            $this->fail('All-currency account must not bypass line currency isolation.');
        } catch (DomainException $error) {
            $this->assertSame('BANK_GL_CURRENCY_UNPROVEN', $error->getMessage());
        }
        unset($e['objects']['JournalEntries'][0]['JournalEntryLines'][0]['FCCurrency']);
        $e['objects']['ChartOfAccounts'][0]['AcctCurrency'] = 'IDR';
        $e['objects']['ChartOfAccounts'][0]['Currency'] = 'USD';
        try {
            $bank->lines($e, $account, '2026-10-31');
            $this->fail('Conflicting currency evidence must fail closed.');
        } catch (DomainException $error) {
            $this->assertSame('BANK_GL_CURRENCY_UNPROVEN', $error->getMessage());
        }
        unset($e['objects']['ChartOfAccounts'][0]['AcctCurrency']);
        $e['objects']['ChartOfAccounts'][0]['Currency'] = 'IDR';
        $this->assertSame('100.0000', $bank->lines($e, $account, '2026-10-31')['1:0']['amount']);
    }
}
