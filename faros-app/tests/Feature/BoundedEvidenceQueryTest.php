<?php

namespace Tests\Feature;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\BoundedEvidenceQuery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BoundedEvidenceQueryTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_bounded_reads_preserve_shared_facts_aggregates_and_later_or_predicates(string $module): void
    {
        $this->financeFixture();
        $objects = $module === 'ar' ? $this->arObjects() : $this->apParityObjects();
        $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $model = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
        $field = $module.'_analysis_run_id';
        $ids = [];
        foreach ([0, 1] as $iteration) {
            $snapshot = $this->snapshot($objects);
            $run = $engine->request($this->maker, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02',
                'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
            $engine->execute($run->id);
            $engine->verify($this->maker, $run->fresh());
            $ids[] = $run->id;
        }
        $this->assertSame(0, DB::table($module.'_document_results')->where($field, $ids[1])->count());
        $view = fn () => DB::table($module.'_logical_document_results');
        $bounded = fn () => app(BoundedEvidenceQuery::class)->documents($module, $ids);
        $normalize = fn ($query) => $query->orderBy($field)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertSame($normalize($view()->whereIn($field, $ids)), $normalize($bounded()));
        $this->assertSame($view()->whereIn($field, $ids)->count(), $model::whereIn($field, $ids)->count());
        $this->assertEquals($view()->whereIn($field, $ids)->sum('open_amount'), $model::whereIn($field, $ids)->sum('open_amount'));
        $query = $model::where($field, $ids[0]);
        $first = $query->count();
        $this->assertGreaterThan(0, $first);
        $query->orWhere($field, $ids[1]);
        $this->assertSame($first * 2, $query->count());
        $this->assertCount($first * 2, $query->get());
        $this->assertSame(0, $model::whereIn($field, [])->count());
        $this->assertSame(0, $model::where($field, $ids[0])->where($field, $ids[1])->count());

        // Metadata-only invalidation must not materialize encrypted financial payloads.
        $columns = ['id', $field, 'family', 'source_key'];
        $metadata = app(BoundedEvidenceQuery::class)->documents($module, $ids, columns: $columns);
        $this->assertStringNotContainsString('payload', $metadata->toSql());
        $this->assertSame(
            $view()->whereIn($field, $ids)->orderBy($field)->orderBy('id')->get($columns)->toJson(),
            $metadata->orderBy($field)->orderBy('id')->get($columns)->toJson(),
        );

        // A membership pointing across source namespaces must remain invisible.
        $foreign = $run->replicate();
        $foreign->id = (string) Str::uuid();
        $foreign->company_db = 'FOREIGN_SYNTHETIC_CONTEXT';
        $foreign->request_key = (string) Str::uuid();
        $foreign->save();
        DB::table($module.'_analysis_row_links')->insert(['analysis_run_id' => $foreign->id,
            'row_set_id' => DB::table($module.'_analysis_row_links')->where('analysis_run_id', $run->id)->value('row_set_id')]);
        $this->assertSame(0, $view()->where($field, $foreign->id)->count());
        $this->assertSame(0, $model::where($field, $foreign->id)->count());
    }
}
