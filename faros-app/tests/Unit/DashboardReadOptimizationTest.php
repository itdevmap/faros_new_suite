<?php

namespace Tests\Unit;

use App\Models\AuditEvent;
use App\Models\ReconciliationCase;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\AnalysisResultRecords;
use App\Services\Reconciliation\BoundedEvidenceQuery;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reporting\ManagementReports;
use App\Support\DisplayCodeDependencies;
use DomainException;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\SplFileInfo;
use Tests\Support\IsolatedAlgorithmApplication;

/** Offline query compilation and original-proof/cache-invalidation checks. */
class DashboardReadOptimizationTest extends TestCase
{
    use IsolatedAlgorithmApplication {
        setUp as private createApplication;
        tearDown as private releaseApplication;
    }

    private array $temporary = [];

    protected function setUp(): void
    {
        $this->createApplication();
        File::swap(new Filesystem);
    }

    private function releaseRoot(): string
    {
        return defined('FAROS_DASHBOARD_STAGE') ? FAROS_DASHBOARD_STAGE : base_path();
    }

    private function sourceFile(string $relative, string $contents): SplFileInfo
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-display-code-');
        $this->temporary[] = $path;
        file_put_contents($path, $contents);

        return new SplFileInfo($path, dirname($relative), $relative);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporary as $path) {
            unlink($path);
        }
        Mockery::close();
        $this->releaseApplication();
    }

    public function test_metadata_queries_lookup_members_by_primary_key_without_materializing_global_history(): void
    {
        DB::swap(new MySqlConnection(fn () => throw new \RuntimeException('DATABASE_ACCESS_FORBIDDEN'), 'offline'));
        app()->instance(AnalysisResultRecords::class, new class extends AnalysisResultRecords
        {
            public function ready(): bool
            {
                return true;
            }
        });
        Schema::swap(Mockery::mock(Builder::class));
        Schema::shouldReceive('hasIndex')->twice()->andReturn(false);
        foreach (['ar', 'ap'] as $module) {
            $field = $module.'_analysis_run_id';
            $query = (new BoundedEvidenceQuery)->documents($module, ['run-A', 'run-B'], columns: ['id', $field, 'family', 'source_key']);
            $sql = $query->toSql();
            $this->assertStringNotContainsString('distinct', $sql);
            $this->assertStringNotContainsString('payload', $sql);
            $this->assertStringContainsString('`r`.`id` = `j`.`result_id`', $sql);
            foreach (['company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_version', 'currency_code'] as $scope) {
                $this->assertStringContainsString('`origin`.`'.$scope.'` = `context`.`'.$scope.'`', $sql);
            }
            $this->assertSame(['run-A', 'run-B', 'run-A', 'run-B'], $query->getBindings());
            $this->assertStringContainsString('not exists', $sql, 'Legacy rows must remain excluded when shared membership exists.');
        }
    }

    public function test_identity_index_hint_is_optional_and_keeps_the_same_membership_query(): void
    {
        DB::swap(new MySqlConnection(fn () => throw new \RuntimeException('DATABASE_ACCESS_FORBIDDEN'), 'offline'));
        app()->instance(AnalysisResultRecords::class, new class extends AnalysisResultRecords
        {
            public function ready(): bool
            {
                return true;
            }
        });
        Schema::swap(Mockery::mock(Builder::class));
        foreach (['ar', 'ap'] as $module) {
            Schema::shouldReceive('hasIndex')->once()->with($module.'_document_results', $module.'_display_identity_lookup')->andReturn(true);
            $field = $module.'_analysis_run_id';
            $query = (new BoundedEvidenceQuery)->documents($module, ['selected'], columns: ['id', $field, 'family', 'source_key']);
            $this->assertStringContainsString('USE INDEX ('.$module.'_display_identity_lookup)', $query->toSql());
            $this->assertStringNotContainsString('payload', $query->toSql());
            $this->assertSame(['selected', 'selected'], $query->getBindings());
        }
    }

    public function test_exact_performance_release_keeps_all_existing_display_source_tokens(): void
    {
        $root = $this->releaseRoot();
        $rules = require $root.'/config/display_code_equivalence.php';
        config(['display_code_equivalence' => $rules]);
        foreach ($rules['files'] as $relative => $versions) {
            [$directory, $file] = explode('/', $relative, 2);
            $contents = file_get_contents($root.'/app/'.$relative);
            $actual = hash('sha256', $contents);
            $this->assertArrayHasKey($actual, $versions, $relative.' must have an exact release mapping.');
            $fixture = $this->sourceFile($file, $contents);
            File::shouldReceive('allFiles')->once()->with(app_path($directory))->andReturn([$fixture]);
            $entry = (new DisplayCodeDependencies)->directory($directory)[$fixture->getPathname()];
            $this->assertSame($versions[$actual], $entry['hash']);
            $this->assertSame($file, $entry['relative']);
        }
    }

    public function test_unknown_source_edits_and_new_files_still_invalidate_the_display(): void
    {
        $root = $this->releaseRoot();
        $rules = require $root.'/config/display_code_equivalence.php';
        config(['display_code_equivalence' => $rules]);
        foreach ($rules['files'] as $relative => $versions) {
            [$directory, $file] = explode('/', $relative, 2);
            $contents = file_get_contents($root.'/app/'.$relative)."\n// subsequent source edit\n";
            $fixture = $this->sourceFile($file, $contents);
            File::shouldReceive('allFiles')->once()->with(app_path($directory))->andReturn([$fixture]);
            $entry = (new DisplayCodeDependencies)->directory($directory)[$fixture->getPathname()];
            $this->assertSame(hash('sha256', $contents), $entry['hash']);
            $this->assertNotContains($entry['hash'], array_values($versions));
        }
        $fixture = $this->sourceFile('NewUnmappedService.php', '<?php // new dependency');
        File::shouldReceive('allFiles')->once()->with(app_path('Services'))->andReturn([$fixture]);
        $this->assertSame(hash_file('sha256', $fixture->getPathname()), (new DisplayCodeDependencies)->directory('Services')[$fixture->getPathname()]['hash']);
    }

    public function test_preloaded_report_events_still_require_canonical_case_integrity_and_original_signature(): void
    {
        $case = (new ReconciliationCase)->setRawAttributes(['id' => 'case', 'company_id' => 5]);
        $event = (new AuditEvent)->setRawAttributes(['id' => 'event', 'entity_id' => 'case', 'company_id' => 5,
            'before_data' => null, 'after_data' => '{"status":"draft"}', 'event_hash' => 'signed-original']);
        $workflow = Mockery::mock(ReconciliationWorkflow::class);
        $workflow->shouldReceive('integrity')->twice()->with($case);
        app()->instance(ReconciliationWorkflow::class, $workflow);
        $audit = Mockery::mock(AuditTrailService::class);
        $audit->shouldReceive('authenticateRecord')->twice()->with($event->getRawOriginal())->andReturn(true, false);
        app()->instance(AuditTrailService::class, $audit);
        $method = new \ReflectionMethod(ManagementReports::class, 'caseProof');
        $method->invoke(new ManagementReports, $case, $event);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('REPORT_WORKFLOW_INTEGRITY');
        $method->invoke(new ManagementReports, $case, $event);
    }
}
