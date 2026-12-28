<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Reporting\ReportRegistry;
use App\Services\SecurityAdministration;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class WorkspaceNavigationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_authorized_navigation_groups_and_statement_tab_alias_share_the_existing_workspace(): void
    {
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
        $this->give($this->maker, 'system_admin');
        $reportRole = Role::create(['code' => 'layout_report_reader', 'label' => 'Synthetic report reader', 'is_active' => true]);
        $reportRole->permissions()->sync(DB::table('permissions')->whereIn('code', app(ReportRegistry::class)->rights('bank'))->pluck('id'));
        $this->give($this->maker, $reportRole->code);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'faros'])->assertRedirect();

        $response = $this->get('/workspace/statements?tab=Dokumen%20Kartu%20Kredit')->assertOk()->assertViewHas('tab', 'Kartu Kredit');
        $this->assertSame(['utama', 'rekonsiliasi', 'integrasi', 'administrasi'], $this->attributes($response, '//*[@data-nav-group]', 'data-nav-group'));
        $this->assertSame(['statements', 'bank', 'ar', 'ap', 'closing'], $this->attributes($response, '//*[@data-nav-group="rekonsiliasi"]//*[@data-nav-item]', 'data-nav-item'));
        $this->assertSame(['administration', 'master-data'], $this->attributes($response, '//*[@data-nav-group="administrasi"]//*[@data-nav-item]', 'data-nav-item'));
        $this->assertSame(['statements'], $this->attributes($response, '//nav//*[@data-nav-item and @aria-current="page"]', 'data-nav-item'));
        $hiddenSidebarUrls = [
            route('dashboard.bank-consolidation'),
            route('workspace.show', ['module' => 'working-capital', 'mode' => 'operational']),
            route('reports.index'),
        ];
        $searchUrls = $this->attributes($response, '//*[@data-menu-result]', 'href');
        foreach ($hiddenSidebarUrls as $url) {
            $this->assertContains($url, $searchUrls);
        }
        $this->assertSame($this->attributes($response, '//*[@data-nav-item]', 'href'), array_values(array_diff($searchUrls, $hiddenSidebarUrls)));
        $this->assertSame(1, count($this->attributes($response, '//nav[@aria-label="Dokumen Bank"]/a[@aria-current="page" and span="Inbox Masuk"]', 'href')));
        $response->assertDontSee('aria-label="Alat Inbox Masuk"', false);
        $this->assertSame(['Dokumen Bank'], $this->attributes($response, '//section[.//h1]/following-sibling::nav[1][@aria-label="Dokumen Bank"]', 'aria-label'));
        $this->assertSame(['v3-sidebar'], $this->attributes($response, '//*[@data-v3-sidebar-toggle]', 'aria-controls'));

        $response = $this->get('/workspace/statements?tab=Inbox%20Masuk')->assertOk()->assertViewHas('tab', 'Email Inbox')->assertSee('Email Gmail');
        $this->assertSame(['statements'], $this->attributes($response, '//nav//*[@data-nav-item and @aria-current="page"]', 'data-nav-item'));
        $this->assertSame(1, count($this->attributes($response, '//nav[@aria-label="Dokumen Bank"]/a[@aria-current="page" and span="Inbox Masuk"]', 'href')));
        $this->assertSame(['Dokumen Bank'], $this->attributes($response, '//*[@data-canonical-page="statements"]/section[.//h1]/following-sibling::*[1][self::nav and @aria-label="Dokumen Bank"]', 'aria-label'));
        $this->assertSame(['statements'], $this->attributes($this->get('/workspace/statements')->assertOk(), '//nav//*[@data-nav-item and @aria-current="page"]', 'data-nav-item'));
        foreach ($hiddenSidebarUrls as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_sidebar_and_menu_search_hide_inaccessible_modules_and_preserve_route_guards(): void
    {
        $this->financeFixture();
        $reader = User::factory()->create();
        $role = Role::create(['code' => 'layout_intake_reader', 'label' => 'Synthetic intake reader', 'is_active' => true]);
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('code', 'bank.statement.view')->value('id')]);
        DB::table('user_roles')->insert(['user_id' => $reader->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $reader->id, $this->company->id, true, false);
        $this->actingAs($reader)->post('/context/source', ['source_choice' => 'faros'])->assertRedirect();

        $response = $this->get('/workspace/statements?tab=Email%20Inbox')->assertOk();
        $this->assertSame(['utama', 'rekonsiliasi', 'administrasi'], $this->attributes($response, '//*[@data-nav-group]', 'data-nav-group'));
        $this->assertSame(['dashboard', 'statements', 'master-data'], $this->attributes($response, '//*[@data-nav-item]', 'data-nav-item'));
        $this->assertSame($this->attributes($response, '//*[@data-nav-item]', 'href'), $this->attributes($response, '//*[@data-menu-result]', 'href'));
        $response->assertDontSee('Tagihan Kartu Kredit');
        $response->assertDontSee('data-inbox-kind', false);
        $this->get('/workspace/statements?card_list=1')->assertForbidden();
        $this->get('/workspace/statements?jenis_dokumen=kartu-kredit')->assertForbidden();
        $this->get('/workspace/statements?tab=Kartu%20Kredit')->assertForbidden();
        $this->get('/workspace/master-data?tab=Bank')->assertForbidden();
    }

    public function test_card_only_reader_can_open_inbox_tools_with_their_existing_access(): void
    {
        $this->financeFixture();
        $reader = User::factory()->create();
        $role = Role::create(['code' => 'layout_credit_card_reader', 'label' => 'Synthetic card reader', 'is_active' => true]);
        $permission = DB::table('permissions')->where('code', \App\Services\Intake\CreditCardDocuments::VIEW)->value('id');
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $permission]);
        DB::table('user_roles')->insert(['user_id' => $reader->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $reader->id, $this->company->id, true, false);

        $page = $this->actingAs($reader)->get('/workspace/statements?tab=Kartu+Kredit')->assertOk();
        $this->assertCount(1, $this->attributes($page, '//nav[@aria-label="Dokumen Bank"]/a', 'href'));
        $page->assertDontSee('aria-label="Alat Inbox Masuk"', false);
        $this->get('/workspace/statements')->assertOk()->assertViewHas('inboxKind', 'kartu-kredit');
        $this->get('/workspace/statements?card_list=1')->assertOk()->assertViewHas('tab', 'Email Inbox')
            ->assertSee('Daftar tagihan kartu kredit')->assertDontSee('data-control-dialog="inbox-upload"', false);
        $this->get('/workspace/statements?tab=Review+%26+Approval')->assertForbidden();
    }

    private function attributes(TestResponse $response, string $query, string $attribute): array
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return array_map(fn ($node) => $node->getAttribute($attribute), iterator_to_array((new DOMXPath($document))->query($query)));
    }
}
