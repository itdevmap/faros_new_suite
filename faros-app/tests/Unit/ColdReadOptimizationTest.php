<?php

namespace Tests\Unit;

use App\Models\SapSnapshotRow;
use App\Services\AuditReadIndex;
use App\Services\AuditTrailService;
use App\Services\EvidencePayloadStore;
use App\Services\ManagedWorkerSupervisor;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\ReconciliationRuntime;
use App\Services\Reconciliation\SnapshotPayloadBudget;
use App\Services\Sap\SapRuntime;
use Illuminate\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** No application bootstrap, network, worker execution or QA database. */
class ColdReadOptimizationTest extends TestCase
{
    private function primedEvent(?object $record): MatchingEvidence
    {
        app()->instance(BankDisplayReadScope::class, new class($record) extends BankDisplayReadScope
        {
            private Collection $records;

            public function __construct(?object $record)
            {
                $this->records = collect(['entity' => $record]);
            }

            public function remember(string $key, callable $load): mixed
            {
                return $this->records;
            }
        });

        return new MatchingEvidence;
    }

    public function test_primed_audit_record_is_authenticated_each_time_and_model_changes_cannot_alter_it(): void
    {
        $evidence = $this->primedEvent((object) ['id' => 'proof', 'action' => 'matching.test', 'entity_id' => 'entity', 'after_data' => '{"checksum":"expected"}']);
        $audit = Mockery::mock(AuditTrailService::class);
        $audit->shouldReceive('authenticateRecord')->twice()->with(Mockery::on(fn ($row) => $row['after_data'] === '{"checksum":"expected"}'))->andReturnTrue();
        app()->instance(AuditTrailService::class, $audit);
        DB::shouldReceive('connection')->never();
        $first = $evidence->event('matching.test', 'entity', 'expected');
        $first->after_data = ['checksum' => 'changed-by-caller'];
        $this->assertSame('expected', $evidence->event('matching.test', 'entity', 'expected')->after_data['checksum']);
    }

    public function test_primed_evidence_with_invalid_signature_is_rejected(): void
    {
        $evidence = $this->primedEvent((object) ['id' => 'proof', 'action' => 'matching.test', 'entity_id' => 'entity', 'after_data' => '{"checksum":"expected"}']);
        $audit = Mockery::mock(AuditTrailService::class);
        $audit->shouldReceive('authenticateRecord')->once()->andReturnFalse();
        app()->instance(AuditTrailService::class, $audit);
        $this->expectExceptionMessage('BANK_MATCH_EVIDENCE_INTEGRITY');
        $evidence->event('matching.test', 'entity', 'expected');
    }

    public function test_a_missing_primed_proof_is_rejected_without_a_duplicate_query(): void
    {
        DB::shouldReceive('connection')->never();
        $evidence = $this->primedEvent(null);
        $this->expectExceptionMessage('BANK_MATCH_EVIDENCE_INTEGRITY');
        $evidence->event('matching.test', 'entity', 'expected');
    }

    public function test_local_write_discards_transaction_scoped_read_memos(): void
    {
        $pdo = Mockery::mock(\PDO::class);
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getPdo')->andReturn($pdo);
        DB::shouldReceive('connection')->andReturn($connection);
        DB::shouldReceive('transactionLevel')->andReturn(1);
        $scope = new BankDisplayReadScope;
        foreach (['active' => true, 'level' => 1, 'connection' => spl_object_id($pdo)] as $field => $value) {
            (new \ReflectionProperty($scope, $field))->setValue($scope, $value);
        }
        $this->assertSame('first', $scope->remember('proof', fn () => 'first'));
        $scope->query('UPDATE bank_match_current SET version = version + 1');
        $this->assertSame('second', $scope->remember('proof', fn () => 'second'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(dirname(__DIR__, 2));
        $app->instance('config', new Repository);
        $app->instance('env', 'unit');
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        DB::swap(Mockery::mock(DatabaseManager::class));
        Schema::swap(Mockery::mock(\Illuminate\Database\Schema\Builder::class));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Application::setInstance(null);
        parent::tearDown();
    }

    public function test_preflight_preserves_plaintext_and_actual_stored_size_limits_and_missing_reference_sentinel(): void
    {
        $query = Mockery::mock(Builder::class);
        DB::shouldReceive('table')->once()->with('evidence_payload_versions')->andReturn($query);
        $query->shouldReceive('whereIn')->once()->with('id', Mockery::on(fn ($ids) => $ids->all() === ['known', 'missing']))->andReturnSelf();
        $query->shouldReceive('select')->once()->with(['id', 'plain_bytes'])->andReturnSelf();
        $query->shouldReceive('selectRaw')->once()->with('OCTET_LENGTH(payload) AS stored_bytes')->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([(object) ['id' => 'known', 'plain_bytes' => 500, 'stored_bytes' => 3500]]));
        $rows = collect([
            (object) ['object_type' => 'Invoices', 'payload_id' => 'known', 'inline_bytes' => 10, 'stored_bytes' => 75],
            (object) ['object_type' => 'Invoices', 'payload_id' => null, 'inline_bytes' => 700, 'stored_bytes' => 600],
            (object) ['object_type' => 'JournalEntries', 'payload_id' => 'missing', 'inline_bytes' => 10, 'stored_bytes' => 75],
        ]);
        $sizes = collect();
        (new \ReflectionMethod(SnapshotPayloadBudget::class, 'accumulate'))->invoke(new SnapshotPayloadBudget, $sizes, $rows, true);
        $this->assertSame(2212, $sizes['Invoices']->encrypted_bytes);
        $this->assertSame(1512, $sizes['Invoices']->largest);
        $this->assertSame(3500, $sizes['Invoices']->stored_largest);
        $this->assertSame(2147483647, $sizes['JournalEntries']->largest);
        $this->assertSame(2147483647, $sizes['JournalEntries']->stored_largest);
    }

    public function test_unavailable_shared_storage_fails_conservatively_without_loading_payloads(): void
    {
        DB::shouldReceive('table')->never();
        $rows = collect([(object) ['object_type' => 'Invoices', 'payload_id' => 'missing', 'inline_bytes' => 1, 'stored_bytes' => 75]]);
        $sizes = collect();
        (new \ReflectionMethod(SnapshotPayloadBudget::class, 'accumulate'))->invoke(new SnapshotPayloadBudget, $sizes, $rows, false);
        $this->assertSame(2147483647, $sizes['Invoices']->encrypted_bytes);
    }

    public function test_audit_lookup_uses_installed_legacy_covering_index_when_new_index_is_missing(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getName')->andReturn('unit');
        $connection->shouldReceive('getDatabaseName')->andReturn('no_database');
        $connection->shouldReceive('getPdo')->andReturn(Mockery::mock(\PDO::class));
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        DB::shouldReceive('connection')->andReturn($connection);
        Schema::shouldReceive('hasIndex')->once()->with('audit_events', 'audit_entity_action_sequence')->andReturnFalse();
        Schema::shouldReceive('hasIndex')->once()->with('audit_events', 'v2_audit_entity_action_sequence')->andReturnTrue();
        $query = Mockery::mock(Builder::class);
        $query->shouldReceive('useIndex')->once()->with('v2_audit_entity_action_sequence')->andReturnSelf();
        $this->assertSame($query, (new AuditReadIndex)->prefer($query, 'audit_entity_action_sequence'));
    }

    public function test_priming_existing_payloads_does_not_refetch_them(): void
    {
        $id = str_repeat('a', 64);
        $row = (new SapSnapshotRow)->setRawAttributes(['payload' => EvidencePayloadStore::PREFIX.$id], true);
        $query = Mockery::mock(Builder::class);
        DB::shouldReceive('table')->once()->with('evidence_payload_versions')->andReturn($query);
        $query->shouldReceive('whereIn')->once()->with('id', [$id])->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([(object) ['id' => $id, 'payload' => 'ciphertext']]));
        $store = new EvidencePayloadStore;
        $store->prime([$row]);
        $store->prime([$row]);
        $this->addToAssertionCount(1);
    }

    public function test_managed_sap_and_reconciliation_children_exit_when_idle(): void
    {
        $supervisor = new class extends ManagedWorkerSupervisor
        {
            public function command(string $kind): string
            {
                return $this->child($kind)->getCommandLine();
            }
        };
        foreach (['sap', 'reconciliation', 'matching', 'display', 'dashboard'] as $kind) {
            $this->assertStringContainsString('--stop-when-empty', $supervisor->command($kind));
        }
    }

    public function test_empty_sap_and_reconciliation_queues_never_start_a_heavy_child(): void
    {
        foreach (['sap' => ['sap'], 'reconciliation' => ['bank_matching', 'reconciliation_batches']] as $kind => $queues) {
            $path = sys_get_temp_dir().'/faros-idle-unit-'.bin2hex(random_bytes(6));
            $supervisor = new class($path) extends ManagedWorkerSupervisor
            {
                public array $queues = [];

                public function __construct(private string $path) {}

                public function runtime(string $kind): SapRuntime|ReconciliationRuntime
                {
                    return new class($this->path) extends ReconciliationRuntime
                    {
                        public function __construct(private string $path) {}

                        public function path(): string
                        {
                            return $this->path;
                        }
                    };
                }

                protected function hasReadWork(array $queues): bool
                {
                    $this->queues = $queues;

                    return false;
                }

                protected function pause(int $milliseconds): void
                {
                    file_put_contents($this->path.'.stop', 'stop');
                }

                protected function child(string $kind): Process
                {
                    throw new \LogicException('Unexpected worker execution');
                }
            };
            try {
                $this->assertSame(0, $supervisor->run($kind));
                $this->assertSame($queues, $supervisor->queues);
            } finally {
                foreach (glob($path.'.*') as $file) {
                    unlink($file);
                }
            }
        }
    }

    public function test_batched_candidate_links_preserve_order_and_empty_results_without_per_result_queries(): void
    {
        app()->instance(BankDisplayReadScope::class, new class extends BankDisplayReadScope
        {
            private array $values = [];

            public function remember(string $key, callable $load): mixed
            {
                return $this->values[$key] ??= $load();
            }
        });
        $query = Mockery::mock(Builder::class);
        DB::shouldReceive('table')->once()->with('bank_match_candidate_links')->andReturn($query);
        $query->shouldReceive('whereIn')->once()->with('bank_match_result_id', Mockery::on(fn ($ids) => $ids->all() === ['result-A', 'result-B']))->andReturnSelf();
        $query->shouldReceive('orderBy')->once()->with('rank')->andReturnSelf();
        $query->shouldReceive('get')->once()->with(['bank_match_result_id', 'candidate_id'])->andReturn(collect([
            (object) ['bank_match_result_id' => 'result-A', 'candidate_id' => 'second-id'],
            (object) ['bank_match_result_id' => 'result-A', 'candidate_id' => 'first-id'],
        ]));
        $evidence = new MatchingEvidence;
        $evidence->primeCandidateOrders([
            (object) ['id' => 'result-A', 'payload' => ['candidate_order' => ['second-id', 'first-id']]],
            (object) ['id' => 'result-B', 'payload' => ['candidate_order' => []]],
        ]);
        $this->assertSame(['second-id', 'first-id'], $evidence->candidateOrder('result-A'));
        $this->assertSame([], $evidence->candidateOrder('result-B'));
    }

    public function test_financial_reads_outside_display_scope_keep_reading_fresh_candidate_orders(): void
    {
        app()->instance(BankDisplayReadScope::class, new BankDisplayReadScope);
        $query = Mockery::mock(Builder::class);
        DB::shouldReceive('table')->twice()->with('bank_match_candidate_links')->andReturn($query);
        $query->shouldReceive('where')->twice()->with('bank_match_result_id', 'result-A')->andReturnSelf();
        $query->shouldReceive('orderBy')->twice()->with('rank')->andReturnSelf();
        $query->shouldReceive('pluck')->twice()->with('candidate_id')->andReturn(collect(['old']), collect(['new']));
        $evidence = new MatchingEvidence;
        $this->assertSame(['old'], $evidence->candidateOrder('result-A'));
        $this->assertSame(['new'], $evidence->candidateOrder('result-A'));
    }

    public function test_latest_proofs_use_one_consistent_head_and_sequence_batch_and_preserve_missing_entities(): void
    {
        $memo = collect();
        $scope = Mockery::mock(BankDisplayReadScope::class);
        $scope->shouldReceive('remember')->twice()->with('latest-audit-records:matching.test', Mockery::type('callable'))->andReturn($memo);
        app()->instance(BankDisplayReadScope::class, $scope);
        DB::shouldReceive('transaction')->once()->andReturnUsing(fn ($read) => $read());
        $heads = Mockery::mock(Builder::class);
        $proofs = Mockery::mock(Builder::class);
        DB::shouldReceive('table')->with('audit_events')->twice()->andReturn($heads, $proofs);
        $index = Mockery::mock(AuditReadIndex::class);
        $index->shouldReceive('prefer')->once()->with($heads, 'audit_entity_action_sequence')->andReturn($heads);
        app()->instance(AuditReadIndex::class, $index);
        $heads->shouldReceive('selectRaw')->once()->with('entity_id,MAX(sequence) AS latest_sequence')->andReturnSelf();
        $heads->shouldReceive('where')->once()->with('action', 'matching.test')->andReturnSelf();
        $heads->shouldReceive('whereIn')->once()->with('entity_id', Mockery::on(fn ($ids) => $ids->all() === ['A', 'B', 'missing']))->andReturnSelf();
        $heads->shouldReceive('groupBy')->once()->with('entity_id')->andReturnSelf();
        $heads->shouldReceive('pluck')->once()->with('latest_sequence')->andReturn(collect([11, 22]));
        $proofs->shouldReceive('whereIn')->once()->with('sequence', Mockery::on(fn ($ids) => $ids->all() === [11, 22]))->andReturnSelf();
        $proofs->shouldReceive('get')->once()->withNoArgs()->andReturn(collect([
            (object) ['entity_id' => 'B', 'sequence' => 22, 'after_data' => '{"checksum":"B"}'],
            (object) ['entity_id' => 'A', 'sequence' => 11, 'after_data' => '{"checksum":"A"}'],
        ]));
        $evidence = new MatchingEvidence;
        $loaded = $evidence->latestRecords('matching.test', ['A', 'B', 'missing', 'A']);
        $this->assertSame(['A', 'B'], $loaded->keys()->all());
        $this->assertSame('{"checksum":"A"}', $loaded['A']->after_data);
        $this->assertTrue($memo->has('missing'));
        $this->assertNull($memo->get('missing'));
        $this->assertSame(['A', 'B'], $evidence->latestRecords('matching.test', ['B', 'missing', 'A'])->keys()->all());
    }

    public function test_empty_proof_heads_do_not_read_payloads_or_create_evidence(): void
    {
        $scope = Mockery::mock(BankDisplayReadScope::class);
        $scope->shouldReceive('remember')->once()->andReturn(collect());
        app()->instance(BankDisplayReadScope::class, $scope);
        DB::shouldReceive('transaction')->once()->andReturnUsing(fn ($read) => $read());
        $heads = Mockery::mock(Builder::class);
        DB::shouldReceive('table')->once()->with('audit_events')->andReturn($heads);
        $index = Mockery::mock(AuditReadIndex::class);
        $index->shouldReceive('prefer')->once()->andReturn($heads);
        app()->instance(AuditReadIndex::class, $index);
        foreach (['selectRaw', 'where', 'whereIn', 'groupBy'] as $method) {
            $heads->shouldReceive($method)->once()->andReturnSelf();
        }
        $heads->shouldReceive('pluck')->once()->andReturn(collect());
        $this->assertSame([], (new MatchingEvidence)->latestRecords('matching.test', ['missing'])->all());
    }
}
