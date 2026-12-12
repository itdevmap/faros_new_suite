<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\BankAllocation;
use App\Models\BankMatchCurrent;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\BankDocumentHandoff;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankDocumentHandoffTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar', 0, 1], ['ap', 1, 0]];
    }

    #[DataProvider('modules')]
    public function test_unmatched_bank_row_routes_to_document_scope_and_can_only_link_one_active_case(string $module, int $bankIndex, int $otherIndex): void
    {
        config(['v2.matching' => true, 'v2.ar_workspace' => true, 'v2.ap_workspace' => true]);
        $this->financeFixture();
        $objects = ($module === 'ar' ? $this->arObjects() : $this->apObjects()) + ['IncomingPayments' => [], 'VendorPayments' => []];
        foreach ($objects['JournalEntries'] as &$journal) {
            foreach ($journal['JournalEntryLines'] as &$line) {
                if ($line['AccountCode'] === $this->account->gl_account) {
                    $line['AccountCode'] = 'OTHER_GL';
                }
            }
            unset($line);
        }
        unset($journal);
        $this->sap = $this->snapshot($objects, '2026-10-20', '2026-11-02');
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $matching->execute($run->id);
        self::assertSame('completed', $run->fresh()->status);
        $transaction = $this->tx[$bankIndex];
        self::assertSame('UNMATCHED', BankMatchCurrent::findOrFail($transaction->id)->matching_status);

        $handoffs = app(BankDocumentHandoff::class);
        try {
            $handoffs->open($this->maker, $this->tx[$otherIndex]->id, $module, $this->sap->id, '2026-11-02');
            self::fail('Cash direction must match the selected document module.');
        } catch (DomainException $error) {
            self::assertSame('BANK_HANDOFF_UNAVAILABLE', $error->getMessage());
        }
        $event = $handoffs->open($this->maker, $transaction->id, $module, $this->sap->id, '2026-11-02');
        self::assertSame($event->id, $handoffs->open($this->maker, $transaction->id, $module, $this->sap->id, '2026-11-02')->id);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $bankUrl = '/workspace/bank?'.http_build_query(['tab' => 'Matching', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'cutoff' => $run->cutoff, 'bank_transaction_id' => $transaction->id]);
        $this->get($bankUrl)->assertOk()->assertSee('Proses Rekon '.strtoupper($module));
        $this->post('/bank/handoffs', ['bank_transaction_id' => $transaction->id, 'module' => $module,
            'snapshot_id' => $this->sap->id, 'cutoff' => $run->cutoff, '_source_revision' => session(GlobalSourceContext::KEY)['revision']])
            ->assertRedirectToRoute('workspace.show', ['module' => $module, 'mode' => 'operational', 'handoff_id' => $event->id]);
        $this->get('/workspace/'.$module.'?mode=operational&handoff_id='.$event->id)->assertOk()->assertSee('Mutasi Bank terkait');
        $this->get('/workspace/'.($module === 'ar' ? 'ap' : 'ar').'?mode=operational&handoff_id='.$event->id)->assertNotFound();

        $workflow = app(ReconciliationWorkflow::class);
        $input = ($module === 'ar' ? $this->arInput() : $this->apInput()) + ['handoff_id' => $event->id];
        $case = $workflow->createDocument($this->maker, $module, $input);
        $link = AuditEvent::where('action', 'bank.document_handoff_linked')->where('entity_id', $transaction->id)->sole();
        self::assertSame($case->id, $link->after_data['entity_ids']['case']);
        $this->get($bankUrl)->assertOk()->assertSee('Lihat proses '.strtoupper($module))
            ->assertDontSee('Proses Rekon '.strtoupper($module));
        self::assertSame(0, BankAllocation::count());
        $input['request_key'] = (string) Str::uuid();
        $this->expectExceptionObject(new DomainException('BANK_HANDOFF_ALREADY_LINKED'));
        $workflow->createDocument($this->maker, $module, $input);
    }
}
