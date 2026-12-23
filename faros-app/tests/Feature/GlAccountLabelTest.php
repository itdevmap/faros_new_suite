<?php

namespace Tests\Feature;

use App\Support\GlAccountLabel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class GlAccountLabelTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        foreach ($this->objects['ChartOfAccounts'] as &$row) {
            if ($row['Code'] === 'BANK_GL') {
                $row['Name'] = 'Bank Operasional';
            }
        }
        unset($row);
        $this->sap = $this->snapshot();
    }

    public function test_label_uses_the_selected_source_and_snapshot_and_leaves_the_code_intact(): void
    {
        $labels = app(GlAccountLabel::class);
        $this->assertSame('Bank Operasional', $labels->name($this->maker, 'BANK_GL', $this->source->id, $this->sap->id));
        $this->assertStringContainsString('BANK_GL', $labels->label($this->maker, 'BANK_GL', $this->source->id));
        $this->assertStringContainsString('Bank Operasional', $labels->label($this->maker, 'BANK_GL', $this->source->id));
        $this->assertNull($labels->name($this->maker, 'BANK_GL', null, $this->sap->id));
        $this->assertNull($labels->name($this->maker, 'BANK_GL', $this->source->id, '00000000-0000-4000-8000-000000000000'));
        $this->assertNull($labels->name($this->maker, 'MISSING', $this->source->id, $this->sap->id));
        $this->assertNull($labels->name(null, 'BANK_GL', $this->source->id));
    }

    public function test_revoking_company_access_prevents_reuse_of_a_name_read_earlier_in_the_request(): void
    {
        $labels = app(GlAccountLabel::class);
        $this->assertNotNull($labels->name($this->maker, 'BANK_GL', $this->source->id));
        DB::table('user_company_access')->where('user_id', $this->maker->id)->update(['can_view' => false]);
        $this->assertNull($labels->name($this->maker, 'BANK_GL', $this->source->id));
    }

    public function test_the_shared_component_escapes_the_code_and_displays_the_name(): void
    {
        $this->actingAs($this->maker);
        $html = Blade::render('<x-ui.gl-account code="BANK_GL" :source-id="$id" :snapshot-id="$snapshot" />',
            ['id' => $this->source->id, 'snapshot' => $this->sap->id]);
        $this->assertStringContainsString('Bank Operasional', $html);
        $escaped = Blade::render('<x-ui.gl-account :code="$code" />', ['code' => '<script>alert(1)</script>']);
        $this->assertStringNotContainsString('<script>', $escaped);
        $this->assertStringContainsString('&lt;script&gt;', $escaped);
    }

    public function test_table_names_are_read_in_one_scoped_batch_and_revocation_is_still_checked(): void
    {
        DB::enableQueryLog();
        try {
            $labels = app(GlAccountLabel::class);
            $names = $labels->names($this->maker, ['BANK_GL', 'BANK_GL', 'AR_GL', 'MISSING'], $this->source->id, $this->sap->id);
            $this->assertSame('Bank Operasional', $names['BANK_GL']);
            $this->assertNull($names['MISSING']);
            $reads = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'from `sap_snapshot_rows`'));
            $this->assertCount(1, $reads);
            DB::table('user_company_access')->where('user_id', $this->maker->id)->update(['can_view' => false]);
            $this->assertSame(['BANK_GL' => null], $labels->names($this->maker, ['BANK_GL'], $this->source->id, $this->sap->id));
        } finally {
            DB::disableQueryLog();
        }
    }
}
