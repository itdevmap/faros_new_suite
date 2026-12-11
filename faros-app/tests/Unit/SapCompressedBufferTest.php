<?php

namespace Tests\Unit;

use App\Services\Sap\SapSnapshotBuffer;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class SapCompressedBufferTest extends TestCase
{
    private function stream(SapSnapshotBuffer $buffer)
    {
        return (new \ReflectionProperty($buffer, 'stream'))->getValue($buffer);
    }

    public function test_compressed_encrypted_roundtrip_preserves_existing_canonical_digest_and_decimals(): void
    {
        $documents = ['ChartOfAccounts' => [], 'Invoices' => [['DocEntry' => 1, 'DocDate' => '2025-12-31', 'DocTotal' => '9999999999999999.1234', 'Text' => "SYNTHETIC_PRIVATE_\u{1F4B0}"]], 'VendorPayments' => [['DocEntry' => 1, 'DocTotal' => '0.0001']]];
        $buffer = new SapSnapshotBuffer;
        foreach ($documents as $object => $rows) {
            $buffer->beginObject($object);
            foreach ($rows as $row) $buffer->append($row);
        }
        $this->assertSame(hash('sha256', json_encode($documents, JSON_THROW_ON_ERROR)), $buffer->digest());
        $stream = $this->stream($buffer); rewind($stream);
        $this->assertStringNotContainsString('SYNTHETIC_PRIVATE_', stream_get_contents($stream));
        $actual = iterator_to_array($buffer->rows());
        $this->assertSame($documents['Invoices'][0], $actual[0]['row']);
        $this->assertSame($documents['VendorPayments'][0], $actual[1]['row']);
        $this->assertSame('Invoices', $actual[0]['object']);
        $path = stream_get_meta_data($stream)['uri']; $buffer->close();
        $this->assertFileDoesNotExist($path);
    }

    public function test_more_than_256_mib_plain_rows_fit_bounded_spool_without_accumulating_rows(): void
    {
        config(['sap.max_buffer_bytes' => 16 * 1024 * 1024]);
        $buffer = new SapSnapshotBuffer; $buffer->beginObject('Invoices');
        $row = ['DocEntry' => 1, 'DocTotal' => '9999999999999999.1234', 'Text' => 'SYNTHETIC_PRIVATE_'.str_repeat('repeat-safe-data-', 1024)];
        $rawBytes = 0;
        for ($i = 1; $i <= 20000; $i++) {
            $row['DocEntry'] = $i; $rawBytes += strlen(json_encode($row)); $buffer->append($row);
        }
        $this->assertGreaterThan(256 * 1024 * 1024, $rawBytes);
        $this->assertLessThan(16 * 1024 * 1024, fstat($this->stream($buffer))['size']);
        $this->assertSame(20000, $buffer->count());
        $count = 0; $exact = true;
        foreach ($buffer->rows() as $item) { $count++; $exact = $exact && $item['row']['DocEntry'] === $count && $item['row']['DocTotal'] === '9999999999999999.1234'; }
        $this->assertSame(20000, $count); $this->assertTrue($exact); $buffer->close();
    }

    public function test_encrypted_spool_limit_still_rejects_incompressible_data(): void
    {
        config(['sap.max_buffer_bytes' => 1024]);
        $buffer = new SapSnapshotBuffer; $buffer->beginObject('Invoices');
        $this->expectExceptionMessage('SAP_BUFFER_LIMIT');
        $buffer->append(['DocEntry' => 1, 'Text' => base64_encode(random_bytes(4096))]);
    }

    public function test_malformed_compressed_row_is_rejected_after_authenticated_decryption(): void
    {
        $buffer = new SapSnapshotBuffer; $buffer->beginObject('Invoices');
        $stream = $this->stream($buffer);
        fwrite($stream, Crypt::encryptString('invalid-deflate-stream')."\n");
        $this->expectExceptionMessage('SAP_BUFFER_CORRUPT');
        iterator_to_array($buffer->rows());
    }
}
