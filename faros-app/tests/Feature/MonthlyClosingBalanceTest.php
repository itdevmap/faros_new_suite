<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reporting\MonthlyClosing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class MonthlyClosingBalanceTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_closing_uses_same_date_approved_bank_and_prepared_sap_balances(): void
    {
        $this->financeFixture();
        $objects = $this->objects;
        $objects['JournalEntries'][0]['JournalEntryLines'][0]['Debit'] = '1050000';
        $objects['JournalEntries'][0]['JournalEntryLines'][1]['Credit'] = '1050000';
        $objects['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = '180000';
        $objects['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = '180000';
        $objects['JournalEntries'][1]['JournalEntryLines'][] = ['Line_ID' => 2, 'AccountCode' => 'BANK_GL', 'Debit' => '10000', 'Credit' => '0'];
        $objects['JournalEntries'][1]['JournalEntryLines'][] = ['Line_ID' => 3, 'AccountCode' => 'BANK_GL', 'Debit' => '0', 'Credit' => '10000'];
        $objects['JournalEntries'][2]['JournalEntryLines'][0]['Credit'] = '310000';
        $objects['JournalEntries'][2]['JournalEntryLines'][1]['Debit'] = '310000';
        $snapshot = $this->snapshot($objects);
        $input = ['company_ids' => [$this->company->id], 'environment' => 'Testing', 'currency' => 'IDR',
            'period_start' => '2026-11-01', 'cutoff' => '2026-11-02', 'sla_hours' => 48];
        $role = Role::create(['code' => 'closing_qa_'.Str::lower(Str::random(8)), 'label' => 'Testing Closing report']);
        $role->permissions()->sync(Permission::whereIn('code', ['reports.capture', 'reports.export'])->pluck('id'));
        $this->maker->roles()->attach($role);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Queue::fake();
        CarbonImmutable::setTestNow('2026-11-02 15:00:00 Asia/Jakarta');
        try {
            $closing = app(MonthlyClosing::class);
            $before = $closing->check($this->maker, $input)['workpaper']['banks'][0]['balance'];
            $this->assertSame('900000.0000', $before['bank']);
            $this->assertNull($before['difference']);

            app(BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $snapshot->id, '2026-11-02', dailyOnly: true);
            $daily = $closing->check($this->maker, $input)['workpaper']['banks'][0]['bridge'];
            $this->assertSame('-50000.0000', $daily['opening']['effect']);
            $this->assertSame('30000.0000', $daily['net']['effect']);
            $this->assertNull($daily['in']['effect']);
            $this->assertNull($daily['out']['effect']);

            app(BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $snapshot->id, '2026-11-02', linesOnly: true);
            $response = $this->actingAs($this->maker)->get(route('workspace.show', ['module' => 'closing'] + $input))
                ->assertOk()->assertSee('data-closing-balance-bridge', false)->assertSee('920.000')
                ->assertSee('-20.000')->assertSee('Saldo bank lebih rendah');
            $bank = $response->viewData('closing')['workpaper']['banks'][0];
            $this->assertSame('-20000.0000', $bank['balance']['difference']);
            $this->assertSame($snapshot->id, $bank['balance']['snapshot_id']);
            $this->assertSame(['-50000.0000', '10000.0000', '20000.0000', '30000.0000', '-20000.0000'], array_column($bank['bridge'], 'effect'));
            $saved = $closing->captureCheck($this->maker, $input, $response->viewData('closing')['fingerprint'], (string) Str::uuid(), 'Pemeriksaan QA');

            CarbonImmutable::setTestNow('2026-11-03 15:00:00 Asia/Jakarta');
            $nextDay = $closing->check($this->maker, $input)['workpaper']['banks'][0]['balance'];
            $this->assertSame('2026-11-03', $nextDay['date']);
            $this->assertNull($nextDay['bank']);
            $this->assertNull($nextDay['gl']);
            $this->assertNull($nextDay['difference']);
            $this->get(route('management.show', ['report' => $saved->id]))
                ->assertOk()->assertSee('-50.000')->assertSee('Pemeriksaan QA')->assertSee('Pembentuk selisih saldo');
            $this->assertSame(MonthlyClosing::CHECK_KIND, $saved->report_kind);
            Queue::assertNothingPushed();
            Http::assertNothingSent();
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
