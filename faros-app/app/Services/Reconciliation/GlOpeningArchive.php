<?php

namespace App\Services\Reconciliation;

use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Locate an unchanged signed sidecar after its database connection has moved. */
final class GlOpeningArchive
{
    /** The caller must authenticate the completion audit before using its checksum. */
    public function read(string $currentPrefix, string $run, string $checksum): array
    {
        if (! Str::isUuid($run) || ! preg_match('/^[a-f0-9]{64}$/D', $checksum)) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }

        $disk = Storage::disk('local');
        // An existing damaged current copy must never be hidden by another copy.
        if ($disk->exists($currentPrefix.'/proof.enc')) {
            return $this->candidate($currentPrefix, $run, $checksum);
        }

        $scopes = $disk->directories('sap-bank-gl');
        if (count($scopes) > 2048) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }
        foreach ($scopes as $scope) {
            if (! preg_match('~^sap-bank-gl/[a-f0-9]{64}$~D', $scope)) {
                continue;
            }
            $prefix = $scope.'/'.$run;
            if (! $disk->exists($prefix.'/proof.enc')) {
                continue;
            }
            try {
                return $this->candidate($prefix, $run, $checksum);
            } catch (DomainException) {
                // Only this audit's exact ciphertext and archive location qualify.
            }
        }

        throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
    }

    private function candidate(string $prefix, string $run, string $checksum): array
    {
        if (! preg_match('~^sap-bank-gl/[a-f0-9]{64}/'.preg_quote($run, '~').'$~D', $prefix)) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }
        $disk = Storage::disk('local');
        $root = realpath($disk->path('sap-bank-gl'));
        $path = realpath($disk->path($prefix.'/proof.enc'));
        if ($root === false || $path === false
            || ! str_starts_with(str_replace('\\', '/', $path), rtrim(str_replace('\\', '/', $root), '/').'/')
            || ! is_file($path) || ! is_readable($path)) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }
        $fileChecksum = hash_file('sha256', $path);
        if (! is_string($fileChecksum) || ! hash_equals($checksum, $fileChecksum)) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }
        $encrypted = file_get_contents($path);
        if (! is_string($encrypted) || ! hash_equals($checksum, hash('sha256', $encrypted))) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }
        try {
            $payload = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }
        $archive = match ($payload['basis'] ?? null) {
            'native_local_coa_less_all_later_journals' => 'anchor-journals.enc',
            'first_journal_through_cutoff' => 'journals.enc',
            default => null,
        };
        if ($archive === null || ($payload['archive'] ?? null) !== $prefix.'/'.$archive) {
            throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
        }

        return ['prefix' => $prefix, 'payload' => $payload];
    }
}
