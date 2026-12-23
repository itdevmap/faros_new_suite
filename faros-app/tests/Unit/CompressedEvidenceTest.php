<?php

namespace Tests\Unit;

use App\Casts\CompressedEvidence;
use App\Models\ArAnalysisRun;
use App\Services\EvidencePayloadCodec;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class CompressedEvidenceTest extends TestCase
{
    public function test_run_manifest_codec_reads_legacy_and_writes_bounded_compact_evidence(): void
    {
        $payload = ['manifest' => array_fill(0, 1000, str_repeat('a', 64)), 'summary' => ['amount' => '200.0000']];
        $codec = new CompressedEvidence;
        $model = new ArAnalysisRun;
        $legacy = Crypt::encryptString(json_encode($payload));
        $stored = $codec->set($model, 'payload', $payload, []);
        $this->assertStringStartsWith(EvidencePayloadCodec::PREFIX, $stored);
        $this->assertLessThan(strlen($legacy) / 10, strlen($stored));
        $this->assertSame($payload, $codec->get($model, 'payload', $legacy, []));
        $this->assertSame($payload, $codec->get($model, 'payload', $stored, []));
    }
}
