<?php

namespace App\Services\Parsing;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\SapDataSource;
use App\Models\StatementImport;
use App\Models\StatementImportRow;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RowInventory
{
    public function persist(StatementParseRun $run, StatementImport $source, array $result): void
    {
        if (! config('v2.inventory') || ! isset($result['source_records'])) {
            return;
        }
        if (StatementImportRow::where('statement_parse_run_id', $run->id)->exists()) {
            throw new DomainException('INVENTORY_ALREADY_RECORDED');
        }
        $account = BankAccount::findOrFail($source->bank_account_id);
        $sap = $account->sap_data_source_id ? SapDataSource::findOrFail($account->sap_data_source_id) : null;
        $normalized = collect($result['rows'])->keyBy('source_row');
        $header = $result['auto_mapping']['header_row'] ?? $result['header_row'] ?? 0;
        $hashes = [];
        $rows = [];
        $seen = [];
        foreach ($result['source_records'] as $record) {
            $position = $record['source_row'];
            $n = $normalized->get($position);
            $cells = $record['cells'] ?? [];
            $text = implode(' ', $cells);
            $kind = 'TRANSACTION';
            $disposition = 'UNRESOLVED';
            $reason = null;
            if (! array_filter($cells, fn ($v) => trim((string) $v) !== '')) {
                $kind = 'BLANK';
                $disposition = 'NON_TRANSACTION';
            } elseif ($position === $header) {
                $kind = 'HEADER';
                $disposition = 'NON_TRANSACTION';
            } elseif ($position < $header || ($n===null && (app(CsvRecordKind::class)->isContext($cells) || in_array($record['verified_context'] ?? null, ['RECONCILED_TOTALS_FOOTER','EXCEL_REPORT_CONTEXT'], true)))) {
                $kind = 'CONTEXT';
                $disposition = 'NON_TRANSACTION';
            } elseif ($n !== null) {
                $disposition = empty($n['errors']) ? 'ACCEPTED' : 'REJECTED';
                $reason = empty($n['errors']) ? null : 'ROW_NORMALIZATION_REJECTED';
                if ($disposition === 'ACCEPTED') {
                    $fingerprint = app(StatementValidation::class)->fingerprint($account, $n);
                    if (isset($seen[$fingerprint])) {
                        $disposition = trim($n['native_id'] ?? '') !== '' ? 'DUPLICATE' : 'UNRESOLVED';
                        $reason = $disposition === 'DUPLICATE' ? 'SOURCE_NATIVE_ID_REPEATED' : 'ROW_IDENTITY_AMBIGUOUS';
                    }
                    $seen[$fingerprint] = true;
                }
            } else {
                $reason = 'ROW_NOT_NORMALIZED';
            }
            $payload = ['source_row' => $position, 'raw_cells' => $cells, 'normalized' => $n, 'line_start' => $record['line_start'] ?? null, 'line_end' => $record['line_end'] ?? null, 'record_kind' => $kind, 'disposition' => $disposition, 'reason_code' => $reason, 'source_checksum' => $source->checksum];
            $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $hashes[] = $hash;
            $rows[] = ['id' => (string) Str::uuid(), 'statement_parse_run_id' => $run->id, 'statement_import_id' => $source->id, 'company_id' => $source->company_id, 'bank_account_id' => $account->id, 'sap_data_source_id' => $sap?->id, 'company_db' => $sap?->company_db, 'environment' => $source->environment, 'source_row' => $position, 'line_start' => $payload['line_start'], 'line_end' => $payload['line_end'], 'record_kind' => $kind, 'disposition' => $disposition, 'reason_code' => $reason, 'source_checksum' => $source->checksum, 'content_hash' => $hash, 'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'created_at' => now('UTC')];
        }
        foreach (array_chunk($rows, config('v2.chunk_size', 250)) as $chunk) {
            DB::table('statement_import_rows')->insert($chunk);
        }
        app(AuditTrailService::class)->append('statements', 'inventory.completed', 'statement_parse_run', $run->id, $run->actor_id, $source->company_id, after: ['checksum' => hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR)), 'counts' => $this->counts($run->id), 'status' => 'inventoried']);
    }

    public function counts(string $runId): array
    {
        $groups = StatementImportRow::where('statement_parse_run_id', $runId)->where('record_kind', 'TRANSACTION')->selectRaw('disposition, COUNT(*) AS n')->groupBy('disposition')->pluck('n', 'disposition');
        $out = ['accepted' => 0, 'rejected' => 0, 'duplicate' => 0, 'unresolved' => 0];
        foreach ($out as $key => $_) {
            $out[$key] = (int) ($groups[strtoupper($key)] ?? 0);
        }
        $out['identified'] = array_sum($out);
        $out['source_records'] = StatementImportRow::where('statement_parse_run_id', $runId)->count();
        return $out;
    }

    public function view(User $actor, string $runId, ?string $disposition = null): array
    {
        $run = StatementParseRun::findOrFail($runId);
        $source = StatementImport::findOrFail($run->statement_import_id);
        app(AccessControl::class)->authorize($actor, 'bank.statement.view', $source->company_id);
        $q = StatementImportRow::where('statement_parse_run_id', $runId)->where('company_id', $source->company_id)->where('environment', $source->environment)->where('bank_account_id', $source->bank_account_id);
        $hashes = (clone $q)->orderBy('source_row')->pluck('content_hash')->all();
        $audit = AuditEvent::where('action', 'inventory.completed')->where('entity_id', $runId)->first();
        if (! $audit || ! app(AuditTrailService::class)->authenticate($audit->id) || ! hash_equals($audit->after_data['checksum'] ?? '', hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR))) || $audit->after_data['counts'] != $this->counts($runId)) {
            throw new DomainException('INVENTORY_INTEGRITY');
        }
        if ($disposition !== null && ! in_array($disposition, ['ACCEPTED', 'REJECTED', 'DUPLICATE', 'UNRESOLVED', 'NON_TRANSACTION'], true)) {
            throw new DomainException('INVENTORY_FILTER_INVALID');
        }
        $rows = $q->when($disposition, fn ($query) => $query->where('disposition', $disposition))->orderBy('source_row')->paginate(50)->withQueryString();
        foreach ($rows as $row) {
            if (! hash_equals($row->content_hash, hash('sha256', json_encode($row->payload, JSON_THROW_ON_ERROR)))) {
                throw new DomainException('INVENTORY_INTEGRITY');
            }
        }
        app(AuditTrailService::class)->append('statements', 'inventory.viewed', 'statement_parse_run', $runId, $actor->id, $source->company_id, after: ['counts' => ['visible' => $rows->count()]]);
        return ['run' => $run, 'source' => $source, 'rows' => $rows, 'counts' => $this->counts($runId)];
    }
}
