<?php

namespace Tests\Feature;

use App\Models\BankStatement;
use App\Models\StatementImportRow;
use App\Models\User;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\RowInventory;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ImportInventoryV2Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.inventory' => true]);
        $this->financeFixture();
    }

    private function importRows(int $invalid = 0, bool $multiline = false, bool $hashReference = false): array
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-v2-inventory-');
        $body = "# FAROS SYNTHETIC TEST ONLY\n# Account: QA00001234\n# Currency: IDR\n# Period Start: 2026-11-01\n# Period End: 2026-11-01\n# Opening Balance: 1000\n# Closing Balance: 2000\nDate,Reference,Description,Debit,Credit,Balance\n";
        if($hashReference){$body=str_replace('Date,Reference,','Reference,Date,',$body);}
        for ($i = 1; $i <= 1000; $i++) {
            $date = $i > 1000 - $invalid ? 'bad-date' : '2026-11-01';
            $description = $multiline && $i === 1 ? '"SYNTHETIC first line'."\n".'second line"' : 'SYNTHETIC';
            $body .= ($hashReference?'#REF-'.$i.','.$date:$date.',REF-'.$i).','.$description.',0,1,'.(1000 + $i)."\n";
        }
        file_put_contents($path, $body);
        try {
            $source = app(StatementIntake::class)->upload($this->maker, $this->account->id, $path, 'synthetic-inventory.csv');
            app(StatementIntake::class)->scan($source->id);
            $run = app(StatementParsing::class)->request($this->maker, $source->id, ['request_key' => (string) Str::uuid()]);
            app(StatementParsing::class)->execute($run->id);
            $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
            return [$run->fresh(), BankStatement::where('statement_parse_run_id', $run->id)->sole()];
        } finally {
            unlink($path);
        }
    }

    public function test_thousand_valid_rows_have_signed_durable_inventory_and_private_paging(): void
    {
        [$run, $statement] = $this->importRows();
        $counts = app(RowInventory::class)->counts($run->id);
        $this->assertSame(1000, $counts['identified']);
        $this->assertSame(1000, $counts['accepted']);
        $this->assertSame(0, $counts['rejected']);
        $this->assertSame('validated_source', $statement->evidence_status);
        $view = app(RowInventory::class)->view($this->maker, $run->id);
        $this->assertCount(50, $view['rows']);
        $raw = DB::table('statement_import_rows')->where('statement_parse_run_id', $run->id)->value('payload');
        $this->assertStringNotContainsString('SYNTHETIC', $raw);
        $this->actingAs($this->maker)->get(route('parsing.inventory', ['module' => 'statements', 'run' => $run->id]))->assertOk()->assertSee('Inventaris Baris')->assertSee('1000');
    }

    public function test_bad_dates_are_990_accepted_10_rejected_and_cannot_be_submitted(): void
    {
        [$run, $statement] = $this->importRows(10);
        $counts = app(RowInventory::class)->counts($run->id);
        $this->assertSame(1000, $counts['identified']);
        $this->assertSame(990, $counts['accepted']);
        $this->assertSame(10, $counts['rejected']);
        $this->assertSame('incomplete', $statement->evidence_status);
        $bad = StatementImportRow::where('statement_parse_run_id', $run->id)->where('disposition', 'REJECTED')->firstOrFail();
        $this->assertNull($bad->payload['normalized']['date']);
        $this->expectExceptionMessage('STATEMENT_SOURCE_INCOMPLETE');
        app(StatementWorkflow::class)->submit($this->maker, $statement->id, $statement->version);
    }

    public function test_hash_prefixed_reference_in_first_column_is_not_silently_treated_as_comment():void
    {
        [$run,$statement]=$this->importRows(0,false,true);$counts=app(RowInventory::class)->counts($run->id);
        $this->assertSame(1000,$counts['identified']);$this->assertSame(1000,$counts['accepted']);
        $this->assertSame('validated_source',$statement->evidence_status);
        $this->assertSame('#REF-1',$statement->normalized_rows[0]['reference']);
    }

    public function test_multiline_records_keep_physical_spans_and_immutable_rows(): void
    {
        [$run] = $this->importRows(0, true);
        $row = StatementImportRow::where('statement_parse_run_id', $run->id)->where('source_row', 9)->firstOrFail();
        $this->assertSame(9, $row->line_start);
        $this->assertSame(10, $row->line_end);
        $this->assertSame(1000, app(RowInventory::class)->counts($run->id)['accepted']);
        $this->expectExceptionMessage('INVENTORY_IMMUTABLE');
        $row->update(['disposition' => 'REJECTED']);
    }

    public function test_cross_company_actor_cannot_read_raw_inventory(): void
    {
        [$run] = $this->importRows();
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('parsing.inventory', ['module' => 'statements', 'run' => $run->id]))->assertForbidden();
    }

    public function test_signed_inventory_rejects_an_extra_forged_record(): void
    {
        [$run] = $this->importRows();
        $existing = StatementImportRow::where('statement_parse_run_id', $run->id)->firstOrFail();
        $copy = $existing->replicate();
        $copy->id = (string) Str::uuid();
        $copy->source_row = 20000;
        $copy->created_at = now('UTC');
        $copy->save();
        $this->expectExceptionMessage('INVENTORY_INTEGRITY');
        app(RowInventory::class)->view($this->maker, $run->id);
    }
}
