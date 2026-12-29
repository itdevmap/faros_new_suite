<?php

namespace Tests\Unit;

use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Parsing\StatementValidation;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reporting\BankMovementDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\ValidationServiceProvider;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\IsolatedAlgorithmApplication;

class BankMovementDashboardTest extends TestCase
{
    use IsolatedAlgorithmApplication {
        setUp as private createApplication;
        tearDown as private releaseApplication;
    }

    private BankMovementDashboard $reader;

    protected function setUp(): void
    {
        $this->createApplication();
        app()->instance('files', new Filesystem);
        config(['faros.data_partition' => 'Production', 'app.locale' => 'en', 'app.fallback_locale' => 'en']);
        app()->register(TranslationServiceProvider::class);
        app()->register(ValidationServiceProvider::class);
        $scope = Mockery::mock(BankDisplayReadScope::class);
        $scope->shouldReceive('run')->andReturnUsing(fn ($read) => $read());
        $scope->shouldReceive('statementProof')->andReturnUsing(fn ($statement) => ['rows' => $statement->normalized_rows, 'validation' => ['validated' => true]]);
        app()->instance(BankDisplayReadScope::class, $scope);
        $proof = Mockery::mock(MatchingEvidence::class)->makePartial();
        $proof->shouldReceive('event')->andReturn(new AuditEvent);
        app()->instance(MatchingEvidence::class, $proof);
        $engine = Mockery::mock(BankReconciliation::class);
        $engine->shouldReceive('bankBatch')->andReturnUsing(fn ($transactions) => $transactions->mapWithKeys(fn ($tx) => [$tx->id => ['id' => $tx->id]])->all());
        app()->instance(BankReconciliation::class, $engine);
        $this->reader = new class extends BankMovementDashboard
        {
            public array $accountRows = [];

            public array $documentRows = [];

            public array $originalRows = [];

            public array $transactionRows = [];

            public function parameters(User $actor, array $input): array
            {
                return $input;
            }

            protected function accounts(array $input): Collection
            {
                return new Models($this->accountRows);
            }

            protected function snapshots(Collection $accounts, array $input): Collection
            {
                return new Models($this->documentRows);
            }

            protected function statements(Collection $snapshots): Collection
            {
                return (new Models($this->originalRows))->keyBy('id');
            }

            protected function transactions(BankAccount $account, Collection $snapshots, array $input): Collection
            {
                return (new Models($this->transactionRows))->where('bank_account_id', $account->id)
                    ->whereBetween('transaction_date', [$input['period_start'], $input['cutoff']])->values();
            }
        };
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Mockery::close();
        $this->releaseApplication();
    }

    private function account(int $id = 1, string $bank = 'BCA', string $currency = 'IDR'): BankAccount
    {
        $account = (new BankAccount)->forceFill(['company_id' => 1, 'bank_code' => $bank, 'currency_code' => $currency,
            'company_label' => 'BU', 'last_four' => '1234', 'environment' => 'Production', 'is_active' => true]);
        $account->id = $id;
        $this->reader->accountRows[] = $account;

        return $account;
    }

    private function row(string $in = '100.0000', string $out = '0.0000', string $date = '2026-12-01'): array
    {
        return ['source_row' => 1, 'date' => $date, 'debit' => $out, 'credit' => $in, 'balance' => '1000.0000',
            'reference' => 'BANK REF', 'description' => 'Bank movement', 'native_id' => ''];
    }

    private function document(BankAccount $account, array $rows, string $from = '2026-12-01', string $to = '2026-12-01'): ApprovedStatementSnapshot
    {
        $id = (string) (count($this->reader->documentRows) + 1);
        $payload = ['period_start' => $from, 'period_end' => $to, 'bank_account_id' => $account->id,
            'company_id' => 1, 'environment' => 'Production', 'currency_code' => $account->currency_code, 'rows' => $rows];
        $snapshot = new ApprovedStatementSnapshot(['id' => $id, 'bank_statement_id' => 's'.$id] + $payload);
        $snapshot->payload = $payload;
        $snapshot->content_hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $this->reader->documentRows[] = $snapshot;
        $this->reader->originalRows[] = new BankStatement(['id' => 's'.$id, 'status' => 'approved',
            'company_id' => 1, 'bank_account_id' => $account->id, 'environment' => 'Production',
            'currency_code' => $account->currency_code, 'period_start' => $from, 'period_end' => $to, 'normalized_rows' => $rows]);
        foreach ($rows as $row) {
            $fingerprint = app(StatementValidation::class)->fingerprint($account, $row);
            if (collect($this->reader->transactionRows)->contains('fingerprint', $fingerprint)) {
                continue;
            }
            $this->reader->transactionRows[] = new BankTransaction(['id' => 'tx'.count($this->reader->transactionRows),
                'bank_account_id' => $account->id, 'fingerprint' => $fingerprint, 'transaction_date' => $row['date'],
                'credit_amount' => $row['credit'], 'debit_amount' => $row['debit']]);
        }

        return $snapshot;
    }

    private function read(string $end = '2026-12-01'): array
    {
        return $this->reader->read(new User, ['company_ids' => [1], 'environment' => 'Production',
            'period_start' => '2026-12-01', 'cutoff' => $end]);
    }

    public function test_overlapping_copies_are_counted_once_and_partial_coverage_is_explicit(): void
    {
        $account = $this->account();
        $this->document($account, [$this->row()]);
        $this->document($account, [$this->row()]);
        $result = $this->read('2026-12-02');
        $this->assertSame('100.0000', $result['totals'][0]['in']);
        $this->assertSame(1, $result['totals'][0]['count']);
        $this->assertSame('PARTIAL', $result['accounts'][0]['status']);
        $this->assertSame(0, $result['totals'][0]['complete']);
        $this->assertSame(1, $result['accounts'][0]['covered_days']);
    }

    public function test_conflicting_overlaps_cannot_double_count_movements(): void
    {
        $account = $this->account();
        $this->document($account, [$this->row()]);
        $this->document($account, [$this->row('200.0000')]);
        $result = $this->read();
        $this->assertSame('UNVERIFIED', $result['accounts'][0]['status']);
        $this->assertNull($result['totals'][0]['in']);
    }

    public function test_zero_movement_is_distinct_from_missing_documents(): void
    {
        $this->document($this->account(), []);
        $this->account(2);
        $result = $this->read();
        $this->assertSame('0.0000', $result['accounts'][0]['in']);
        $this->assertSame('COMPLETE', $result['accounts'][0]['status']);
        $this->assertNull($result['accounts'][1]['in']);
        $this->assertSame('MISSING', $result['accounts'][1]['status']);
        $this->assertSame(1, $result['totals'][0]['available']);
        $this->assertSame(2, $result['totals'][0]['accounts']);
    }

    public function test_tampered_snapshot_is_unavailable_while_other_banks_remain_visible(): void
    {
        $bad = $this->document($this->account(), [$this->row()]);
        $bad->content_hash = str_repeat('0', 64);
        $this->document($this->account(2, 'BNI'), [$this->row('25.0000')]);
        $result = $this->read();
        $this->assertSame('UNVERIFIED', $result['accounts'][0]['status']);
        $this->assertSame('25.0000', $result['totals'][0]['in']);
        $this->assertSame(1, $result['totals'][0]['available']);
    }

    public function test_foreign_namespace_or_unapproved_document_never_contributes(): void
    {
        $snapshot = $this->document($this->account(), [$this->row()]);
        $snapshot->company_id = 99;
        $this->assertNull($this->read()['totals'][0]['in']);
        $snapshot->company_id = 1;
        $this->reader->originalRows[0]->status = 'draft';
        $this->assertNull($this->read()['totals'][0]['in']);
    }

    public function test_canonical_amount_changes_or_missing_rows_are_rejected(): void
    {
        $this->document($this->account(), [$this->row()]);
        $this->reader->transactionRows[0]->credit_amount = '999.0000';
        $this->assertNull($this->read()['totals'][0]['in']);
        $this->reader->transactionRows = [];
        $this->assertNull($this->read()['totals'][0]['in']);
    }

    public function test_totals_group_by_bank_and_currency_and_keep_gross_transfer_legs(): void
    {
        $this->document($this->account(), [$this->row('100.1234')]);
        $this->document($this->account(2), [$this->row('0.0000', '100.1234')]);
        $this->document($this->account(3, 'BCA', 'USD'), [$this->row('5.0000')]);
        $result = $this->read();
        $this->assertCount(2, $result['banks']);
        $this->assertCount(2, $result['totals']);
        $idr = collect($result['totals'])->firstWhere('currency', 'IDR');
        $usd = collect($result['totals'])->firstWhere('currency', 'USD');
        $this->assertSame(['100.1234', '100.1234', '0.0000'], [$idr['in'], $idr['out'], $idr['net']]);
        $this->assertSame('5.0000', $usd['in']);
    }

    public function test_amounts_above_binary_integer_precision_are_summed_exactly(): void
    {
        $this->document($this->account(), [$this->row('999999999999.9999')]);
        $this->document($this->account(2, 'BNI'), [$this->row('0.0001')]);
        $this->assertSame('1000000000000.0000', $this->read()['totals'][0]['in']);
    }

    public function test_parameter_scope_requires_report_and_bank_document_permissions_only(): void
    {
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyScopes')->withArgs(fn ($actor, $rights) => $rights === ['reports.view', 'bank.statement.view'])
            ->andReturn(['reports.view' => [1, 2], 'bank.statement.view' => [1]]);
        app()->instance(AccessControl::class, $access);
        $parameters = (new BankMovementDashboard)->parameters(new User, []);
        $this->assertSame([1], $parameters['company_ids']);
        $this->assertArrayNotHasKey('currency', $parameters);
        $this->expectException(HttpException::class);
        (new BankMovementDashboard)->parameters(new User, ['company_ids' => [2]]);
    }

    public function test_wib_today_is_allowed_and_future_cutoff_is_rejected(): void
    {
        CarbonImmutable::setTestNow('2026-12-28T23:00:00Z');
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyScopes')->andReturn(['reports.view' => [1], 'bank.statement.view' => [1]]);
        app()->instance(AccessControl::class, $access);
        $this->assertSame('2026-12-29', (new BankMovementDashboard)->parameters(new User, [])['cutoff']);
        $this->expectException(ValidationException::class);
        (new BankMovementDashboard)->parameters(new User, ['cutoff' => '2026-12-30']);
    }
}
