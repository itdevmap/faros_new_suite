<?php

namespace Tests\Unit;

use App\Services\Closing\{ClosingDefinition, ClosingPnlClosingPolicy};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClosingPnlClosingPolicyTest extends TestCase
{
    private function rule(): array
    {
        return ['source_id' => 7, 'company_id' => 3, 'journals' => [101 => ['date' => '2026-11-30', 'hash' => str_repeat('a', 64)]]];
    }

    private function line(): array
    {
        return ['source_id' => 7, 'company_id' => 3, 'journal' => '101', 'date' => '2026-11-30',
            'journal_hash' => str_repeat('a', 64), 'original_journal' => null, 'net' => '100'];
    }

    public function test_confirmed_exact_journal_is_excluded_without_rewriting_raw_type(): void
    {
        $line = $this->line();
        $this->assertTrue((new ClosingPnlClosingPolicy)->confirms($line, $this->rule()));
        $this->assertFalse(app(ClosingDefinition::class)->includePnlLine($line, ['pl_confirmed_closing' => $this->rule()]));
        $this->assertNull($line['original_journal']);
        $this->assertFalse((new ClosingPnlClosingPolicy)->confirms(array_replace($line, ['journal' => '102']), $this->rule()));
        $this->assertFalse((new ClosingPnlClosingPolicy)->confirms($line, null));
    }

    public static function changedFields(): array
    {
        return [['source_id', 8], ['company_id', 4], ['date', '2026-12-31'], ['journal_hash', str_repeat('b', 64)], ['journal_hash', null]];
    }

    #[DataProvider('changedFields')]
    public function test_changed_content_or_identity_cannot_reuse_confirmation(string $field, mixed $value): void
    {
        $this->expectExceptionMessage('CLOSING_PNL_CONFIRMED_JOURNAL_CHANGED');
        (new ClosingPnlClosingPolicy)->confirms(array_replace($this->line(), [$field => $value]), $this->rule());
    }

    public function test_explicit_regular_type_conflict_blocks_and_new_unknown_still_blocks(): void
    {
        try {
            (new ClosingPnlClosingPolicy)->confirms(array_replace($this->line(), ['original_journal' => 'ttJournalEntry']), $this->rule());
            $this->fail('Conflicting native type accepted');
        } catch (\DomainException $e) { $this->assertSame('CLOSING_PNL_CONFIRMATION_TYPE_CONFLICT', $e->getMessage()); }
        $this->expectExceptionMessage('REPORT_PNL_JOURNAL_TYPE_UNPROVEN');
        app(ClosingDefinition::class)->includePnlLine(array_replace($this->line(), ['journal' => '102']),
            ['pl_confirmed_closing' => $this->rule(), 'pl_journals' => ['excluded_original_types' => ['ttClosingBalance'], 'evidence_reference' => 'TEST']]);
    }
}
