<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Services\EvidencePayloadCodec;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapClient;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SnapshotIngestCompressionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_sync_persists_compressed_rows_immediately_without_shared_storage_or_maintenance(): void
    {
        config(['performance.shared_payloads' => false]);
        $this->financeFixture();
        $objects = $this->objects;
        $objects['IncomingPayments'][0]['TestOnlySourceMetadata'] = str_repeat('Source field retained — ', 2000);
        $snapshot = $this->snapshot($objects);
        $rows = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->get();
        foreach ($rows as $row) {
            $this->assertStringStartsWith(EvidencePayloadCodec::PREFIX, $row->getRawOriginal('payload'));
            $this->assertSame($row->version_hash, hash('sha256', json_encode($row->payload, JSON_THROW_ON_ERROR)));
        }
        $payment = $rows->firstWhere('object_type', 'IncomingPayments');
        $this->assertSame($objects['IncomingPayments'][0], $payment->payload);
        $this->assertLessThan(strlen(json_encode($payment->payload)) / 4, strlen($payment->getRawOriginal('payload')));
        $read = app(SnapshotEvidence::class)->read($snapshot->id, ['JournalEntries', 'IncomingPayments'], '2026-11-02');
        $this->assertSame($objects['IncomingPayments'], $read['objects']['IncomingPayments']);

        // The compressed footprint must never stand in for decoded memory usage.
        config(['sap.snapshot_read_max_bytes' => 20000]);
        $this->expectExceptionMessage('RECON_SNAPSHOT_MEMORY_BUDGET');
        app(SnapshotEvidence::class)->read($snapshot->id, ['IncomingPayments'], '2026-11-02');
    }

    public function test_codec_reads_old_inline_old_shared_and_new_encodings_without_changing_bytes(): void
    {
        $plain = json_encode(['amount' => '123456789.0100', 'nothing' => null, 'lines' => [[], ['text' => 'Bukti sumber — utuh']]], JSON_THROW_ON_ERROR);
        $codec = app(EvidencePayloadCodec::class);
        $this->assertSame($plain, $codec->decode(Crypt::encryptString($plain)));
        $this->assertSame($plain, $codec->decode(Crypt::encryptString(base64_encode(gzencode($plain, 6))), legacyShared: true));
        $stored = $codec->encode($plain);
        $this->assertSame($plain, $codec->decode($stored));
        $this->assertSame($plain, $codec->decode($stored, legacyShared: true));
    }

    public function test_declared_size_cannot_be_lowered_to_expand_past_the_decoding_budget(): void
    {
        $codec = app(EvidencePayloadCodec::class);
        $stored = $codec->encode(str_repeat('data', 50000));
        $forged = preg_replace('/^FAROS:ECV1:[0-9]+:/', 'FAROS:ECV1:1:', $stored);
        $this->expectException(DomainException::class);
        $codec->decode($forged);
    }

    public function test_new_payload_respects_the_caller_size_limit_before_inflating(): void
    {
        $codec = app(EvidencePayloadCodec::class);
        $stored = $codec->encode(str_repeat('source', 100));
        $this->expectExceptionMessage('EVIDENCE_PAYLOAD_SIZE');
        $codec->decode($stored, maximum: 100);
    }

    public function test_sap_requests_compressed_transfer_and_keeps_existing_response_parsing(): void
    {
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request, $options) {
            $this->assertSame('gzip, deflate', $request->header('Accept-Encoding')[0] ?? null);
            $this->assertTrue($options['decode_content']);
            if (str_ends_with($request->url(), '/Login')) {
                return Http::response(['SessionId' => 'synthetic-compression-session']);
            }
            if (str_ends_with($request->url(), '/Logout')) {
                return Http::response('', 204);
            }

            return Http::response(['value' => [['Code' => 'COMPRESSED_SOURCE', 'Balance' => '123.4500']]]);
        });
        $rows = app(SapClient::class)->session($this->source, fn ($client) => $client->rows($this->source, 'ChartOfAccounts', '2026-11-01', '2026-11-02', fn () => null));
        $this->assertSame([['Code' => 'COMPRESSED_SOURCE', 'Balance' => '123.4500']], $rows);
    }
}
