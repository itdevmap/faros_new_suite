<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\CreditCardAccount;
use App\Services\GlobalSourceContext;
use App\Support\StatementPage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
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

    public function test_every_statement_tab_uses_same_canonical_page_for_faros_and_sap(): void
    {
        $this->actingAs($this->maker);
        foreach (['faros', 'sap:'.$this->source->id] as $source) {
            $this->post('/context/source', ['source_choice' => $source])->assertRedirect();
            foreach (array_diff(config('faros.modules.statements.tabs'), [config('faros.modules.statements.credit_card_tab')]) as $tab) {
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

    public function test_retired_mode_cannot_upload_or_approve(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'preview'])->assertRedirect('/context')->assertSessionHas('control_error');
        $this->post(route('intake.upload'), ['bank_account_id' => $this->account->id, 'mode' => 'preview'])->assertConflict();
    }

    public function test_manual_upload_selectors_and_posts_follow_the_applied_sap_source(): void
    {
        $bank = Bank::create(['code' => 'SOURCE_QA', 'name' => 'Synthetic source bank', 'is_active' => true]);
        $boundCard = CreditCardAccount::create(['bank_id' => $bank->id, 'company_id' => $this->company->id,
            'sap_data_source_id' => $this->source->id, 'environment' => 'Testing', 'name' => 'Bound source card',
            'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true]);
        $foreignCard = $boundCard->replicate()->fill(['sap_data_source_id' => null, 'name' => 'Other source card']);
        $foreignCard->save();
        $foreignAccount = $this->account->replicate()->fill(['sap_data_source_id' => null,
            'account_hash' => str_repeat('c', 64), 'last_four' => '9393', 'gl_account' => null]);
        $foreignAccount->save();

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get('/workspace/statements?tab=Upload+Manual')->assertOk()
            ->assertSee('Bound source card')->assertSee('1234')->assertDontSee('Other source card')->assertDontSee('9393');
        $revision = session(GlobalSourceContext::KEY)['revision'];
        $upload = fn () => UploadedFile::fake()->createWithContent('statement.csv', "date,credit\n2026-11-01,120\n");
        $url = route('intake.document.upload');
        $this->post($url, ['document_type' => 'bank_statement', 'bank_account_id' => $foreignAccount->id,
            '_source_revision' => $revision, 'file' => $upload()], ['Accept' => 'application/json'])->assertNotFound();
        $this->post($url, ['document_type' => 'credit_card_statement', 'card_id' => $foreignCard->id,
            '_source_revision' => $revision, 'file' => $upload()], ['Accept' => 'application/json'])->assertNotFound();
        Http::assertNothingSent();
    }
}
