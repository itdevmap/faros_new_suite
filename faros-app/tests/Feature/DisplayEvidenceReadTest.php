<?php

namespace Tests\Feature;

use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reporting\DashboardDisplayVersion;
use App\Services\Reporting\DashboardVersionGuards;
use App\Support\ViewLoadBudget;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DisplayEvidenceReadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_registered_workspace_uses_the_same_one_second_budget(): void
    {
        foreach (array_keys(config('faros.modules')) as $module) {
            $request = Request::create('/workspace/'.$module);
            ViewLoadBudget::register($request, $module, 'Overview');
            $this->assertSame($module.'.overview', $request->attributes->get('faros.view'));
        }
        $this->assertSame(1000, ViewLoadBudget::MILLISECONDS);
    }

    private const ACTION = 'performance.test_proof';

    private function proof(string $id, int $value = 1): string
    {
        return app(AuditTrailService::class)->append('bank', self::ACTION, 'performance_test', $id,
            after: ['checksum' => app(MatchingEvidence::class)->hash(['value' => $value])]);
    }

    private function countReads(int &$reads): void
    {
        DB::listen(function ($query) use (&$reads): void {
            if (str_contains($query->sql, 'as `proof`')) {
                $reads++;
            }
        });
    }

    public function test_overlapping_proof_sets_are_read_once_inside_a_consistent_display(): void
    {
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $absent = (string) Str::uuid();
        $this->proof($a);
        $this->proof($b);
        $reads = 0;
        $this->countReads($reads);
        app(BankDisplayReadScope::class)->run(function () use ($a, $b, $absent): void {
            $reader = app(MatchingEvidence::class);
            $this->assertCount(2, $reader->latestRecords(self::ACTION, [$a, $b, $a]));
            $this->assertCount(1, $reader->latestRecords(self::ACTION, [$a]));
            $this->assertCount(0, $reader->latestRecords(self::ACTION, [$absent]));
            $this->assertCount(0, $reader->latestRecords(self::ACTION, [$absent]));
            $this->assertCount(0, $reader->latestRecords(self::ACTION, []));
        });
        $this->assertSame(2, $reads);
    }

    public function test_reads_outside_a_display_and_in_new_displays_are_fresh(): void
    {
        $id = (string) Str::uuid();
        $this->proof($id);
        $reads = 0;
        $this->countReads($reads);
        $reader = app(MatchingEvidence::class);
        $reader->latestRecords(self::ACTION, [$id]);
        $reader->latestRecords(self::ACTION, [$id]);
        for ($i = 0; $i < 2; $i++) {
            app(BankDisplayReadScope::class)->run(fn () => $reader->latestRecords(self::ACTION, [$id]));
        }
        $this->assertSame(4, $reads);
    }

    public function test_new_local_proof_invalidates_cached_records_and_still_requires_the_matching_checksum(): void
    {
        $id = (string) Str::uuid();
        $original = $this->proof($id);
        app(BankDisplayReadScope::class)->run(function () use ($id, $original): void {
            $reader = app(MatchingEvidence::class);
            $this->assertSame($original, $reader->latestRecords(self::ACTION, [$id])->get($id)->id);
            $new = $this->proof($id, 2);
            $record = $reader->latestRecords(self::ACTION, [$id])->get($id);
            $this->assertSame($new, $record->id);
            $this->assertSame($new, $reader->event(self::ACTION, $id, $reader->hash(['value' => 2]), $record)->id);
            try {
                $reader->event(self::ACTION, $id, $reader->hash(['value' => 1]), $record);
                $this->fail('Old checksum accepted');
            } catch (DomainException $error) {
                $this->assertSame('BANK_MATCH_EVIDENCE_INTEGRITY', $error->getMessage());
            }
        });
    }

    public function test_rollback_cannot_leave_an_uncommitted_proof_in_the_read_scope(): void
    {
        $id = (string) Str::uuid();
        $original = $this->proof($id);
        app(BankDisplayReadScope::class)->run(function () use ($id, $original): void {
            $reader = app(MatchingEvidence::class);
            try {
                DB::transaction(function () use ($id, $reader): void {
                    $new = $this->proof($id, 2);
                    $this->assertSame($new, $reader->latestRecords(self::ACTION, [$id])->get($id)->id);
                    throw new DomainException('ROLLBACK_TEST');
                });
            } catch (DomainException $error) {
                $this->assertSame('ROLLBACK_TEST', $error->getMessage());
            }
            $this->assertSame($original, $reader->latestRecords(self::ACTION, [$id])->get($id)->id);
        });
    }

    public function test_guarded_audit_stamp_detects_lower_sequence_insertions_and_rejects_update_or_delete(): void
    {
        $this->assertTrue(app(DashboardVersionGuards::class)->read()['audit']);
        $entity = (string) Str::uuid();
        $proof = $this->proof($entity);
        $version = app(DashboardDisplayVersion::class);
        (new \ReflectionProperty($version, 'guards'))->setValue($version, ['audit' => true]);
        $digest = new \ReflectionMethod($version, 'digest');
        $query = fn () => DB::table('audit_events')->where('entity_id', $entity);
        $before = $digest->invoke($version, 'audit_events', $query());
        $insert = (array) DB::table('audit_events')->where('id', $proof)->first();
        $insert['id'] = (string) Str::uuid();
        $insert['sequence'] = 0;
        $insert['event_hash'] = str_repeat('a', 64);
        // An invalid earlier insert must invalidate the display even though MAX
        // does not change. The surrounding test transaction always rolls back.
        DB::table('audit_events')->insert($insert);
        $this->assertNotSame($before, $digest->invoke($version, 'audit_events', $query()));
        foreach (['update', 'delete'] as $operation) {
            try {
                $row = DB::table('audit_events')->where('id', $proof);
                $operation === 'update' ? $row->update(['event_hash' => str_repeat('b', 64)]) : $row->delete();
                $this->fail('Append-only audit guard bypassed');
            } catch (QueryException $error) {
                $this->assertSame('45000', $error->errorInfo[0]);
            }
        }
    }
}
