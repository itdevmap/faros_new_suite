<?php

namespace Tests\Feature;

use App\Support\StatementPage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class FinalPremiumInboxTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    public function test_inbox_selection_keeps_private_evidence_and_navigation_in_the_canonical_page(): void
    {
        $id = $this->statement->statement_import_id;
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $r = $this->get('/workspace/statements?'.http_build_query(['tab' => 'Email Inbox', 'import_id' => $id]));
        $r->assertOk()->assertViewIs(StatementPage::VIEW)->assertViewHas('selectedImport', fn ($i) => $i->id === $id)
            ->assertViewHas('selectedEvidence', fn ($e) => count($e['rows']) > 0)->assertSee('data-inbox-extraction', false);
        $message = $r->viewData('statementPage')['messages'][0];
        parse_str(parse_url($message['url'], PHP_URL_QUERY), $query);
        $this->assertSame('Email Inbox', $query['tab']);
        $this->assertSame($id, $query['import_id']);
        Http::assertNothingSent();
    }

    public function test_server_filters_do_not_leave_an_unselected_document_visible_and_reject_wildcards(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->get('/workspace/statements?tab=Email%20Inbox&origin=gmail')->assertOk()
            ->assertViewHas('imports', fn ($rows) => $rows->total() === 0)->assertViewHas('selectedImport', null)
            ->assertViewHas('selectedEvidence', null)->assertDontSee('synthetic.csv');
        $this->get('/workspace/statements?tab=Email%20Inbox&q='.substr($this->statement->statement_import_id, 0, 8))
            ->assertOk()->assertViewHas('imports', fn ($rows) => $rows->total() === 1);
        $this->getJson('/workspace/statements?tab=Email%20Inbox&q=%25')->assertUnprocessable();
        $this->getJson('/workspace/statements?tab=Email%20Inbox&origin=unknown')->assertUnprocessable();
    }

    public function test_upload_grants_are_applied_before_catalog_limit_and_master_is_paginated(): void
    {
        $this->give($this->maker, 'system_admin');
        $otherCompany = app(\App\Services\SecurityAdministration::class)->company($this->admin, [
            'company_code' => 'CATALOG_OTHER', 'company_name' => 'Synthetic catalog only',
        ]);
        // Unrelated admin-visible masters used to displace later finance-authorized accounts.
        for ($i = 0; $i < 105; $i++) {
            $other = $this->account->replicate();
            $other->company_id = $otherCompany->id;
            $other->sap_data_source_id = null;
            $other->gl_account = null;
            $other->account_hash = hash('sha256', 'catalog-other-'.$i);
            $other->save();
        }
        $late = $this->account->replicate();
        $late->account_hash = hash('sha256', 'catalog-late-authorized');
        $late->bank_code = 'QA_LATE';
        $late->save();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'faros:Testing']);
        $response = $this->get('/workspace/statements?tab=Upload%20Manual');
        $response->assertOk()->assertViewHas('uploadAccounts', fn ($rows) =>
            $rows->contains('id', $late->id) && $rows->every(fn ($a) => $a->company_id === $this->company->id))
            ->assertViewHas('accountPage', fn ($page) => $page->total() >= 107 && $page->count() === 25);
        $this->get('/workspace/statements?tab=Upload%20Manual&account_id='.$late->id)->assertOk()
            ->assertViewHas('accounts', fn ($rows) => $rows->contains('id', $late->id));
        Http::assertNothingSent();
    }

    public function test_configuration_admin_cannot_select_another_users_financial_document(): void
    {
        $this->actingAs($this->admin)->get('/workspace/statements?'.http_build_query([
            'mode' => 'operational', 'tab' => 'Email Inbox', 'import_id' => $this->statement->statement_import_id,
        ]))->assertNotFound();
        Http::assertNothingSent();
    }
}
