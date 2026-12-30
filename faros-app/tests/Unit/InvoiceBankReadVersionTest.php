<?php

namespace Tests\Unit;

use App\Models\SapDataSource;
use App\Services\Reconciliation\InvoiceBankReadVersion;
use PHPUnit\Framework\TestCase;

class InvoiceBankReadVersionTest extends TestCase
{
    private function reader(bool $installed = true): InvoiceBankReadVersion
    {
        return new class($installed) extends InvoiceBankReadVersion
        {
            public array $queried = [];

            public array $values = [];

            public function __construct(private bool $ready) {}

            protected function installed(): bool
            {
                return $this->ready;
            }

            protected function revisions(array $keys): array
            {
                $this->queried[] = $keys;

                return $this->values;
            }
        };
    }

    public function test_version_read_has_four_keys_independent_of_transaction_count(): void
    {
        $reader = $this->reader();
        $reader->values = [InvoiceBankReadVersion::contract() => 1, 'global' => 9, 'source:7' => 1000000, 'company:8' => 12];
        $source = (new SapDataSource)->forceFill(['id' => 7, 'company_id' => 8]);
        $first = $reader->read($source);
        $reader->values['source:7']++;
        $second = $reader->read($source);
        $this->assertNotSame($first, $second);
        $this->assertCount(2, $reader->queried);
        $this->assertCount(4, $reader->queried[0]);
        $this->assertSame($reader->queried[0], $reader->queried[1]);
        $this->assertSame(0, $reader->read((new SapDataSource)->forceFill(['id' => 6, 'company_id' => 8]))['source:6']);
    }

    public function test_missing_installation_or_contract_keeps_the_existing_digest_path(): void
    {
        $source = (new SapDataSource)->forceFill(['id' => 7, 'company_id' => 8]);
        $reader = $this->reader(false);
        $this->assertNull($reader->read($source));
        $this->assertSame([], $reader->queried);
        $reader = $this->reader();
        $reader->values = ['global' => 1];
        $this->assertNull($reader->read($source));
    }

    public function test_installed_migration_and_reader_track_exactly_the_same_dependency_contract(): void
    {
        $migration = require dirname(__DIR__, 2).'/database/migrations/'.InvoiceBankReadVersion::MIGRATION.'.php';
        $tables = (new \ReflectionClass($migration))->getConstant('TABLES');
        $this->assertSame(InvoiceBankReadVersion::TABLES, $tables);
    }
}
