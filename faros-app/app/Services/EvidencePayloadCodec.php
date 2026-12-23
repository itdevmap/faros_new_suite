<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\Crypt;

/** Lossless compression before encryption, with bounded decoding and legacy readers. */
class EvidencePayloadCodec
{
    public const PREFIX = 'FAROS:ECV1:';

    public const MAX_BYTES = 20 * 1024 * 1024;

    public function encode(string $plain, int $maximum = self::MAX_BYTES): string
    {
        $length = strlen($plain);
        if ($length < 1 || $length > $maximum) {
            throw new DomainException('EVIDENCE_PAYLOAD_SIZE');
        }
        $compressed = gzdeflate($plain, 9);
        if ($compressed === false) {
            throw new DomainException('EVIDENCE_PAYLOAD_COMPRESSION');
        }

        return self::PREFIX.$length.':'.Crypt::encryptString($compressed);
    }

    public function decode(string $stored, bool $legacyShared = false, int $maximum = self::MAX_BYTES): string
    {
        if (str_starts_with($stored, self::PREFIX)) {
            $parts = explode(':', $stored, 4);
            $length = $parts[2] ?? '';
            if (! preg_match('/^[1-9][0-9]{0,7}$/D', $length) || (int) $length > $maximum || empty($parts[3])) {
                throw new DomainException('EVIDENCE_PAYLOAD_SIZE');
            }
            $plain = @gzinflate(Crypt::decryptString($parts[3]), (int) $length + 1);
            if (! is_string($plain) || strlen($plain) !== (int) $length) {
                throw new DomainException('EVIDENCE_PAYLOAD_INTEGRITY');
            }

            return $plain;
        }

        $plain = Crypt::decryptString($stored);
        if ($legacyShared) {
            $gzip = base64_decode($plain, true);
            $plain = $gzip === false ? false : @gzdecode($gzip, $maximum + 1);
        }
        if (! is_string($plain) || strlen($plain) > $maximum) {
            throw new DomainException('EVIDENCE_PAYLOAD_SIZE');
        }

        return $plain;
    }

    /** Internal column names only. Budget plaintext before PDO/decompression, not compressed bytes. */
    public static function budgetSql(string $column): string
    {
        if (! preg_match('/^[a-z_]+(?:\.[a-z_]+)?$/D', $column)) {
            throw new DomainException('EVIDENCE_PAYLOAD_SIZE_COLUMN');
        }
        $length = "SUBSTRING_INDEX(SUBSTRING_INDEX($column, ':', 3), ':', -1)";
        $valid = "$length REGEXP '^[1-9][0-9]{0,7}$' AND CAST($length AS UNSIGNED) <= ".self::MAX_BYTES;

        return "CASE WHEN $column LIKE '".self::PREFIX."%' THEN CASE WHEN $valid THEN CAST($length AS UNSIGNED) * 2 + 512 ELSE 2147483647 END ELSE OCTET_LENGTH($column) END";
    }
}
