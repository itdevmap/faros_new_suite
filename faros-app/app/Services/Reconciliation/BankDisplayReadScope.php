<?php

namespace App\Services\Reconciliation;

use App\Models\SapSnapshotRow;
use App\Models\BankStatement;
use App\Services\Parsing\StatementEvidence;
use Illuminate\Support\Facades\DB;

/** One consistent display read. Never shared across requests, transactions or queue jobs. */
class BankDisplayReadScope
{
    private bool $active = false;
    private array $identities = [];
    private array $memo = [];
    private int $level = 0;
    private int $connection = 0;

    public function run(callable $read, int $attempts = 3): mixed
    {
        if ($this->active) { return $read(); }
        return DB::transaction(function () use ($read) {
            $this->active = true;
            $this->level=DB::transactionLevel();$this->connection=spl_object_id(DB::connection()->getPdo());
            try { return $read(); }
            finally { $this->active = false; $this->invalidate(); }
        }, $attempts);
    }

    public function statementProof(BankStatement $statement): array
    {
        return $this->remember('bank-statement-proof:'.$statement->id,
            fn () => app(StatementEvidence::class)->check($statement));
    }

    public function fingerprint(string $snapshotId): string
    {
        $query = SapSnapshotRow::where('sap_snapshot_id', $snapshotId)->toBase();
        if ($this->current() && isset($this->identities[$snapshotId])) { return $this->identities[$snapshotId]['hash']; }
        $hash = hash_init('sha256'); $count = $max = 0;
        foreach ($query->orderBy('id')->select(['id', 'object_type', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'version_hash'])->cursor() as $row) {
            hash_update($hash, json_encode((array) $row, JSON_THROW_ON_ERROR));
            $count++; $max = max($max, (int) $row->id);
        }
        $digest = hash_final($hash);
        if ($this->current()) { $this->identities[$snapshotId] = ['hash' => $digest, 'count' => $count, 'max' => $max]; }
        return $digest;
    }

    private function current(): bool
    {
        if(!$this->active)return false;
        if(DB::transactionLevel()<$this->level||spl_object_id(DB::connection()->getPdo())!==$this->connection){$this->invalidate();return false;}
        return true;
    }

    public function remember(string $key, callable $load): mixed
    {
        if(!$this->current())return $load();
        if(!array_key_exists($key,$this->memo))$this->memo[$key]=$load();
        return $this->memo[$key];
    }

    public function query(string $sql): void
    {
        // No reuse after any local write, including inserts, source/permission
        // changes, corrections or raw prepared DML through another connection.
        if($this->active&&preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE|CREATE)\b/i',$sql))$this->invalidate();
    }

    public function invalidate(): void { $this->identities=[];$this->memo=[]; }
}
