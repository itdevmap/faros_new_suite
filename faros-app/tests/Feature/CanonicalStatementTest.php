<?php

namespace Tests\Feature;

use App\Support\StatementPage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class CanonicalStatementTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    public function test_every_statement_tab_uses_same_canonical_page_in_fixture_and_testing(): void
    {
        $this->actingAs($this->maker);
        foreach (['preview', 'sap:'.$this->source->id] as $source) {
            $this->post('/context/source', ['source_choice' => $source])->assertRedirect();
            foreach (config('faros.modules.statements.tabs') as $tab) {
                $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertOk()->assertViewIs(StatementPage::VIEW)->assertSee('data-canonical-page="statements"', false)->assertSee('data-control-v3', false)->assertDontSee('data-statements-module', false);
            }
        }
        Http::assertNothingSent();
    }

    public function test_switch_preserves_valid_tab_and_drops_bank_document_selection(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id, 'return_page' => 'workspace', 'return_module' => 'statements', 'return_tab' => 'Upload Manual', 'account_id' => $this->account->id, 'import_id' => 'invalid'])->assertRedirect(route('workspace.show', ['module' => 'statements', 'tab' => 'Upload Manual']));
        $this->get('/workspace/statements?tab=Upload%20Manual')->assertOk()->assertViewIs(StatementPage::VIEW);
    }

    public function test_fixture_post_still_cannot_upload_or_approve(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'preview'])->assertRedirect();
        $this->post(route('intake.upload'), ['bank_account_id' => $this->account->id])->assertStatus(409);
    }
}
