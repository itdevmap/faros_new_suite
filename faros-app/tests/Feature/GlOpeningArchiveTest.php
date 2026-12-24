<?php

namespace Tests\Feature;

use App\Services\Reconciliation\GlOpeningArchive;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GlOpeningArchiveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ParallelTesting::resolveTokenUsing(fn () => 'gl-relocation-'.getmypid());
        Storage::fake('local');
    }

    private function proof(): array
    {
        $run = (string) Str::uuid();
        $prefix = 'sap-bank-gl/'.str_repeat('a', 64).'/'.$run;
        $payload = ['basis' => 'first_journal_through_cutoff', 'archive' => $prefix.'/journals.enc'];
        $ciphertext = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
        Storage::disk('local')->put($prefix.'/proof.enc', $ciphertext);

        return ['run' => $run, 'prefix' => $prefix, 'payload' => $payload, 'ciphertext' => $ciphertext,
            'checksum' => hash('sha256', $ciphertext), 'current' => 'sap-bank-gl/'.str_repeat('b', 64).'/'.$run];
    }

    public function test_original_archive_location_is_resolved_without_rewriting_signed_bytes(): void
    {
        $p = $this->proof();
        $this->assertSame(['prefix' => $p['prefix'], 'payload' => $p['payload']],
            app(GlOpeningArchive::class)->read($p['current'], $p['run'], $p['checksum']));
        $this->assertSame($p['ciphertext'], Storage::disk('local')->get($p['prefix'].'/proof.enc'));
        Storage::disk('local')->assertMissing($p['current'].'/proof.enc');
    }

    public function test_current_location_remains_the_normal_read_path(): void
    {
        $p = $this->proof();
        $this->assertSame($p['payload'], app(GlOpeningArchive::class)->read($p['prefix'], $p['run'], $p['checksum'])['payload']);
    }

    public function test_corrupt_current_file_is_not_replaced_by_a_valid_older_copy(): void
    {
        $p = $this->proof();
        Storage::disk('local')->put($p['current'].'/proof.enc', 'corrupt-current');
        $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');
        app(GlOpeningArchive::class)->read($p['current'], $p['run'], $p['checksum']);
    }

    public function test_relocated_ciphertext_cannot_substitute_for_the_authenticated_checksum(): void
    {
        $p = $this->proof();
        $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');
        app(GlOpeningArchive::class)->read($p['current'], $p['run'], str_repeat('0', 64));
    }

    public function test_identical_ciphertext_in_a_wrong_directory_cannot_rebind_its_archive(): void
    {
        $p = $this->proof();
        $wrong = 'sap-bank-gl/'.str_repeat('0', 64).'/'.$p['run'];
        Storage::disk('local')->put($wrong.'/proof.enc', $p['ciphertext']);
        $this->assertSame($p['prefix'], app(GlOpeningArchive::class)->read($p['current'], $p['run'], $p['checksum'])['prefix']);
    }

    public function test_archive_traversal_is_rejected_even_with_a_matching_ciphertext_checksum(): void
    {
        $p = $this->proof();
        $ciphertext = Crypt::encryptString(json_encode(['basis' => 'first_journal_through_cutoff', 'archive' => '../../private.enc']));
        Storage::disk('local')->put($p['prefix'].'/proof.enc', $ciphertext);
        $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');
        app(GlOpeningArchive::class)->read($p['current'], $p['run'], hash('sha256', $ciphertext));
    }

    public function test_a_path_in_place_of_a_run_uuid_is_rejected(): void
    {
        $p = $this->proof();
        $this->expectException(DomainException::class);
        app(GlOpeningArchive::class)->read($p['current'], '../outside', $p['checksum']);
    }
}
