<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Role;
use App\Models\SapCashFlowMaster;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Closing\ClosingCashFlowMaster;
use App\Services\Closing\ClosingDefinition;
use App\Services\GlobalSourceContext;
use App\Services\SecurityCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SapCashFlowMasterTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;

    private SapDataSource $source;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['faros.data_partition' => 'Testing', 'closing.automatic_cash_flow.enabled' => true,
            'sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        app(SecurityCatalog::class)->install();
        $company = Company::create(['company_code' => 'CF_'.Str::upper(Str::random(6)), 'company_name' => 'Synthetic Cash Flow']);
        $this->source = SapDataSource::create(['company_id' => $company->id, 'environment' => 'Testing', 'company_db' => 'Z_CF_QA',
            'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => (string) Str::uuid(),
            'credentials' => ['username' => 'test-reader', 'password' => 'unused-fixture-only'], 'version' => 1, 'is_active' => true, 'last_test_at' => now()]);
        $this->operator = $this->user('finance_supervisor');
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => Role::where('code', $role)->value('id')]);
        DB::table('user_company_access')->insert(['user_id' => $user->id, 'company_id' => $this->source->company_id, 'can_view' => true, 'can_approve' => false]);

        return $user;
    }

    public function test_master_can_be_loaded_once_browsed_and_explicitly_refreshed_without_duplicate_rows(): void
    {
        $label = 'Synthetic receipt';
        Http::fake(function (Request $request) use (&$label) {
            $resource = basename(parse_url($request->url(), PHP_URL_PATH));
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return match ($resource) {
                'Login' => Http::response(['SessionId' => 'synthetic-cash-flow-session']),
                'Logout' => Http::response('', 204),
                'U_GROUP_CASHFLOW' => ($query['$skip'] ?? null) === '1'
                    ? Http::response(['value' => [['Code' => '102', 'U_AA_CF_GROUP' => 'I']]])
                    : Http::response(['value' => $label === null ? [] : [['Code' => '101', 'U_AA_CF_GROUP' => 'O', 'U_AA_CF_POSITIF' => $label]],
                        '@odata.nextLink' => 'U_GROUP_CASHFLOW?$skip=1']),
                'ChartOfAccounts' => Http::response(['value' => [
                    ['Code' => 'CASH', 'Name' => 'Synthetic account 0000000000123', 'CashAccount' => 'tYES'],
                    ['Code' => 'RECEIVABLE', 'Name' => 'Synthetic receivable', 'CashAccount' => 'tNO', 'U_AA_GROUP_CF' => '101'],
                    ['Code' => 'UNMAPPED', 'Name' => 'Synthetic unmapped', 'CashAccount' => 'tNO'],
                ]]),
                default => throw new \RuntimeException('Unexpected SAP request'),
            };
        });

        $context = app(GlobalSourceContext::class)->select($this->operator, 'sap:'.$this->source->id, null);
        $this->actingAs($this->operator)->withSession([GlobalSourceContext::KEY => $context]);
        $post = route('sap.cash-flow-master', $this->source->id);
        $sync = route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $this->source->id]);
        $this->get($sync)->assertOk()->assertSee('Tarik master');
        $this->post($post, ['intent' => 'load', '_source_revision' => $context['revision']])->assertStatus(303)
            ->assertSessionMissing('control_error')->assertSessionHas('status', 'Master Cash Flow tersimpan.');
        Http::assertSentCount(5);
        $hash = SapCashFlowMaster::findOrFail($this->source->id)->content_hash;
        $this->assertDatabaseCount('sap_cash_flow_masters', 1);
        $this->assertSame('102', app(ClosingDefinition::class)->profile($this->source)['cash_flow']['catalog_rows'][1]['Code']);
        $this->get($sync.'&cash_flow_list=groups')->assertOk()->assertSee('Synthetic receipt');
        $this->get($sync.'&cash_flow_list=accounts')->assertOk()->assertSee('Synthetic receivable')->assertSee('••••0123')->assertDontSee('0000000000123');
        $this->post($post, ['intent' => 'load', '_source_revision' => $context['revision']])->assertStatus(303);
        Http::assertSentCount(5);
        $this->post($post, ['intent' => 'refresh', '_source_revision' => $context['revision']])->assertStatus(303);
        Http::assertSentCount(10);
        $this->assertSame($hash, SapCashFlowMaster::findOrFail($this->source->id)->content_hash);
        $this->assertSame(1, AuditEvent::where('action', 'source.cash_flow_master_saved')->where('entity_id', (string) $this->source->id)->count());

        $label = 'Synthetic refreshed receipt';
        $this->post($post, ['intent' => 'refresh', '_source_revision' => $context['revision']])->assertStatus(303);
        $newHash = SapCashFlowMaster::findOrFail($this->source->id)->content_hash;
        $this->assertNotSame($hash, $newHash);
        $this->assertDatabaseCount('sap_cash_flow_masters', 1);
        $this->get($sync.'&cash_flow_list=groups')->assertOk()->assertSee($label);
        $label = null;
        $this->post($post, ['intent' => 'refresh', '_source_revision' => $context['revision']])->assertStatus(303)->assertSessionHas('control_error');
        $this->assertSame($newHash, app(ClosingCashFlowMaster::class)->stored($this->source)['checksum']);
        $this->assertNull(app(ClosingCashFlowMaster::class)->stored((clone $this->source)->forceFill(['version' => 2])));
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET' && ! str_ends_with($request->url(), '/Login') && ! str_ends_with($request->url(), '/Logout'));
    }

    public function test_view_permission_does_not_grant_a_master_pull_and_stale_context_is_rejected(): void
    {
        $user = $this->user('finance_staff');
        $context = app(GlobalSourceContext::class)->select($user, 'sap:'.$this->source->id, null);
        $url = route('sap.cash-flow-master', $this->source->id);
        $this->actingAs($user)->withSession([GlobalSourceContext::KEY => $context]);
        $this->post($url, ['intent' => 'load', '_source_revision' => 'stale'])->assertConflict();
        $this->post($url, ['intent' => 'load', '_source_revision' => $context['revision']])->assertForbidden();
        Http::assertNothingSent();
    }
}
