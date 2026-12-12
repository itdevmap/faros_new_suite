<?php

namespace App\Services\Sap;

use DomainException;
use Generator;
use Illuminate\Support\Facades\Crypt;

/** Encrypted, automatically unlinked temporary rows; never a published snapshot. */
class SapSnapshotBuffer
{
    private $stream;

    private $hash;

    private ?string $object = null;

    private bool $hasRow = false;

    private ?string $digest = null;

    private int $bytes = 0;

    private int $count = 0;

    private ?array $coaRowHashes = null;

    public int $journalCount = 0;

    public ?string $firstFetchedJournalDate = null;

    public function __construct()
    {
        $this->stream = tmpfile();
        if ($this->stream === false) {
            throw new DomainException('SAP_BUFFER_UNAVAILABLE');
        }
        $this->hash = hash_init('sha256');
        hash_update($this->hash, '{');
    }

    public function beginObject(string $object): void
    {
        if ($this->digest !== null) {
            throw new DomainException('SAP_BUFFER_SEALED');
        }
        if ($this->object !== null) {
            hash_update($this->hash, '],');
        }
        hash_update($this->hash, json_encode($object, JSON_THROW_ON_ERROR).':[');
        $this->object = $object;
        $this->hasRow = false;
        if ($object === 'ChartOfAccounts') {
            $this->coaRowHashes = [];
        }
    }

    public function append(array $row): void
    {
        if ($this->object === null || $this->digest !== null) {
            throw new DomainException('SAP_BUFFER_SEALED');
        }
        $json = json_encode($row, JSON_THROW_ON_ERROR);
        $payload = json_encode(['object' => $this->object, 'row' => $row], JSON_THROW_ON_ERROR);
        if (strlen($payload) > 20 * 1024 * 1024) {
            throw new DomainException('SAP_BUFFER_ROW_LIMIT');
        }
        // Compress before encryption; ciphertext itself cannot be compressed. Only
        // this ephemeral spool changes; canonical hashes and published rows do not.
        $compressed = gzdeflate($payload, 3);
        if ($compressed === false) {
            throw new DomainException('SAP_BUFFER_UNAVAILABLE');
        }
        $line = Crypt::encryptString($compressed)."\n";
        $this->bytes += strlen($line);
        if ($this->bytes > config('sap.max_buffer_bytes', 256 * 1024 * 1024)) {
            throw new DomainException('SAP_BUFFER_LIMIT');
        }
        if (fwrite($this->stream, $line) !== strlen($line)) {
            throw new DomainException('SAP_BUFFER_UNAVAILABLE');
        }
        hash_update($this->hash, ($this->hasRow ? ',' : '').$json);
        $this->hasRow = true;
        $this->count++;
        if ($this->object === 'ChartOfAccounts') {
            $metadata = array_intersect_key($row, array_flip(SapCoaAccount::METADATA));
            ksort($metadata);
            $this->coaRowHashes[] = hash('sha256', json_encode($metadata, JSON_THROW_ON_ERROR));
        }
        if ($this->object === 'JournalEntries') {
            $date = substr($row['ReferenceDate'], 0, 10);
            $this->journalCount++;
            $this->firstFetchedJournalDate = $this->firstFetchedJournalDate === null ? $date : min($this->firstFetchedJournalDate, $date);
        }
    }

    public function count(): int
    {
        return $this->count;
    }

    public function coaRowHashes(): ?array
    {
        return $this->coaRowHashes;
    }

    public function digest(): string
    {
        if ($this->digest === null) {
            hash_update($this->hash, $this->object === null ? '}' : ']}');
            $this->digest = hash_final($this->hash);
        }

        return $this->digest;
    }

    public function rows(): Generator
    {
        $this->digest();
        rewind($this->stream);
        while (($line = fgets($this->stream)) !== false) {
            $payload = @gzinflate(Crypt::decryptString(trim($line)), 20 * 1024 * 1024);
            if ($payload === false) {
                throw new DomainException('SAP_BUFFER_CORRUPT');
            }
            yield json_decode($payload, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        }
        if (! feof($this->stream)) {
            throw new DomainException('SAP_BUFFER_UNAVAILABLE');
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
