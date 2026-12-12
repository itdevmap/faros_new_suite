<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Services\AuditTrailService;
use App\Services\Intake\StatementIntake;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankAccountStatusTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    private function endpoint(): string
    {
        return route('intake.account.active', $this->account->id);
    }

    public function test_admin_can_change_status_with_signed_audit_without_changing_financial_history(): void
    {
        $this->actingAs($this->admin)->post($this->endpoint(), ['is_active' => 0, 'expected_active' => 1])->assertRedirect()->assertSessionHas('status');
        $this->assertFalse($this->account->fresh()->is_active);
        $this->assertSame('approved', $this->statement->fresh()->status);
        $this->post($this->endpoint(), ['is_active' => 1, 'expected_active' => 0])->assertRedirect()->assertSessionHas('status');
        $this->assertTrue($this->account->fresh()->is_active);
        $this->assertSame(2, AuditEvent::where('action', 'bank_account.status_changed')->where('entity_id', (string) $this->account->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertNothingSent();
    }

    public function test_finance_role_cannot_change_configuration_even_with_company_access(): void
    {
        $this->actingAs($this->maker)->post($this->endpoint(), ['is_active' => 0, 'expected_active' => 1])->assertForbidden();
        $this->assertTrue($this->account->fresh()->is_active);
    }

    public function test_stale_state_and_invalid_boolean_cannot_change_status(): void
    {
        $this->actingAs($this->admin)->post($this->endpoint(), ['is_active' => 0, 'expected_active' => 0])->assertSessionHas('control_error');
        $this->postJson($this->endpoint(), ['is_active' => 'yes', 'expected_active' => 1])->assertUnprocessable();
        $this->assertTrue($this->account->fresh()->is_active);
        $this->assertSame(0, AuditEvent::where('action', 'bank_account.status_changed')->where('entity_id', (string) $this->account->id)->count());
    }

    public function test_retired_mode_wrong_partition_and_stale_revision_are_denied(): void
    {
        $this->actingAs($this->admin)->post('/context/source', ['source_choice' => 'preview'])->assertRedirect('/context')->assertSessionHas('control_error');
        $input = ['is_active' => 0, 'expected_active' => 1];
        $this->post($this->endpoint(), $input + ['mode' => 'preview'])->assertConflict();
        $this->post('/context/source', ['source_choice' => 'faros'])->assertRedirect('/context');
        $this->post($this->endpoint(), $input + ['_source_revision' => 'stale'])->assertConflict();
        $revision = session('faros.global_source')['revision'];
        $this->post($this->endpoint(), $input + ['environment' => 'Production', '_source_revision' => $revision])->assertConflict();
        $this->assertTrue(BankAccount::withoutGlobalScopes()->findOrFail($this->account->id)->is_active);
    }

    public function test_inactive_source_cannot_be_reactivated_by_activating_its_bank(): void
    {
        app(StatementIntake::class)->accountActive($this->admin, $this->account->id, false, true);
        $this->source->update(['is_active' => false]);
        $this->actingAs($this->admin)->post($this->endpoint(), ['is_active' => 1, 'expected_active' => 0])->assertSessionHas('control_error');
        $this->assertFalse($this->account->fresh()->is_active);
    }

    public function test_reactivation_cannot_duplicate_an_active_gl_mapping(): void
    {
        // Construct a pre-existing inactive master; activation must reject this conflict.
        $other = $this->account->replicate();
        $other->account_hash = hash('sha256', 'synthetic-other-account');
        $other->account_number = 'QA00005678';
        $other->last_four = '5678';
        $other->is_active = false;
        $other->save();
        $this->actingAs($this->admin)->post(route('intake.account.active', $other->id), ['is_active' => 1, 'expected_active' => 0])->assertSessionHas('control_error');
        $this->assertFalse($other->fresh()->is_active);
        Http::assertNothingSent();
    }
}
