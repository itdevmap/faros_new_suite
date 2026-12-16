<?php

namespace App\Services\Parsing;

use App\Models\AuditEvent;
use App\Models\BankStatement;
use App\Models\StatementParseRun;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\Cache;

class ParsingProgress
{
    private function key(string $id): string
    {
        return 'parse-progress:'.hash('sha256', app()->environment().'|'.config('database.connections.mysql.database').'|'.$id);
    }

    // Ephemeral UI telemetry only: never an authorization or auto-submit input.
    public function record(string $id, int $done, int $total, string $unit = 'halaman'): void
    {
        if ($total < 1 || $done < 0 || $done > $total) {
            throw new DomainException('PARSER_PROGRESS_INVALID');
        }
        try {
            Cache::put($this->key($id), ['parsing_percent' => min(99, intdiv($done * 100, $total)), 'processed' => $done, 'total' => $total, 'unit' => $unit], now()->addMinutes(20));
        } catch (\Throwable) { /* Missing telemetry never grants completion or blocks evidence processing. */
        }
    }

    public function score(array $checks): array
    {
        $all = array_replace(array_fill_keys(StatementValidation::REQUIRED_CHECKS, false), $checks);
        $passed = count(array_filter($all, fn ($v) => $v === true));
        $total = count($all);

        return ['validation_percent' => intdiv($passed * 100, $total), 'checks_passed' => $passed, 'checks_total' => $total];
    }

    public function evidence(StatementParseRun $run, BankStatement $s): array
    {
        if ($run->status !== 'completed' || $run->id !== $s->statement_parse_run_id) {
            throw new DomainException('PARSER_PROGRESS_NOT_COMPLETE');
        }
        $proof = app(StatementEvidence::class)->check($s);
        if ($run->statement_import_id !== $s->statement_import_id || $run->source_checksum !== $proof['source']->checksum) {
            throw new DomainException('PARSER_SOURCE_CHANGED');
        }
        $event = AuditEvent::where('action', 'parse.completed')->where('entity_id', $run->id)->first();
        if (! $event || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('STATEMENT_PARSE_AUDIT_MISSING');
        }

        return $proof;
    }

    public function forRun(?StatementParseRun $run): array
    {
        $base = ['parse_status' => $run?->status ?? 'not_requested', 'parsing_percent' => 0, 'processed' => 0, 'total' => null, 'unit' => 'baris', 'validation_percent' => 0, 'checks_passed' => 0, 'checks_total' => count(StatementValidation::REQUIRED_CHECKS), 'validation_state' => 'Belum dinilai', 'submission_state' => 'Belum diajukan', 'poll_submission' => false, 'content_state' => 'Belum dinilai', 'period_state' => 'Belum dinilai', 'period_missing' => false];
        if (! $run) {
            return $base;
        }
        if ($run->status !== 'completed') {
            try {
                $live = Cache::get($this->key($run->id), []);
            } catch (\Throwable) {
                $live = [];
            }

            $action = $run->status === 'failed' ? match($run->error_code) {
                'PARSER_DATE_AMBIGUOUS' => 'Perlu konfirmasi urutan tanggal. Buka hasil & tindakan parsing, pilih DD/MM/YYYY sesuai sumber, lalu baca ulang.',
                'PARSER_MAPPING_REQUIRED','PARSER_AMBIGUOUS_COLUMNS' => 'Susunan kolom belum dikenali. Buka hasil & tindakan parsing untuk memeriksa worksheet atau mapping sumber.',
                'PARSER_BALANCE_MISMATCH' => 'Total debit/kredit atau saldo berjalan berbeda dari sumber. Periksa dokumen asli; mengulang scan tidak memperbaiki perbedaan saldo.',
                default => 'Parsing gagal; periksa alasan pada hasil dokumen sebelum mengulang.',
            } : null;
            return array_replace($base, $live, ['parsing_percent' => min(99, max(0, (int) ($live['parsing_percent'] ?? 0))), 'validation_state' => $run->status === 'failed' ? 'Parsing gagal; belum tervalidasi' : 'Belum dinilai', 'recovery_message'=>$action]);
        }
        try {
            $s = BankStatement::where('statement_parse_run_id', $run->id)->firstOrFail();
            $proof = $this->evidence($run, $s);
            $score = $this->score($proof['validation']['checks']);
            $failedChecks = array_keys(array_filter($proof['validation']['checks'], fn ($value) => $value !== true));
            $periodOnly = $failedChecks === ['period'];
            $missingPeriod = $proof['result']['metadata']['period_start'] === null || $proof['result']['metadata']['period_end'] === null;
            $validationState = $score['validation_percent'] === 100 ? 'Validasi Sistem Lulus' : ($periodOnly
                ? ($missingPeriod ? 'Isi transaksi valid; periode ekspor belum tercatat' : 'Isi transaksi valid; periode sumber perlu diperiksa') : 'Perlu diperiksa');
            if ($failedChecks === ['account_identity']) {
                $validationState = 'Identitas rekening sumber berbeda dari rekening terdaftar; verifikasi nomor rekening lengkap dengan bank sebelum melanjutkan';
            }
            $contentChecks = $proof['validation']['checks'];
            unset($contentChecks['period']);
            $contentValid = ! in_array(false, $contentChecks, true);
            $confirmedPeriod = isset($proof['result']['period_confirmation']);
            $uploadedPeriod = isset($proof['result']['upload_period']);
            $periodState = $missingPeriod ? 'Belum dikonfirmasi' : ($proof['validation']['checks']['period']
                ? ($uploadedPeriod ? 'Periode upload tercatat' : ($confirmedPeriod ? 'Konfirmasi periode unduhan tercatat' : 'Terbaca dari dokumen')) : 'Perlu diperiksa');
            $count = count($proof['rows']);
            $automatic = AuditEvent::where('action', 'statement.auto_submitted')->where('entity_id', $s->id)->exists();
            $state = match ($s->status) {
                'submitted' => $automatic ? 'Diajukan review otomatis' : 'Diajukan review','reviewed' => 'Sudah direview; menunggu approval','approved' => 'Sudah disetujui','superseded' => 'Versi lama','changes_requested' => 'Perlu perbaikan',default => $score['validation_percent'] === 100 ? 'Menunggu pengajuan review' : 'Ditahan: validasi belum 100%'
            };
            $blocked = AuditEvent::where('action', 'statement.auto_submit_blocked')->where('entity_id', $s->id)->exists();
            if ($s->status === 'draft' && $blocked) {
                $state = 'Pengajuan otomatis tertahan; periksa hak akses/kebijakan';
            } elseif ($s->status === 'draft' && $periodOnly) {
                $state = $missingPeriod ? 'Ditahan: cakupan periode ekspor belum terkonfirmasi' : 'Ditahan: periode sumber belum valid';
            }

            return array_replace($base, $score, ['parsing_percent' => 100, 'processed' => $count, 'total' => $count, 'unit' => 'transaksi', 'validation_state' => $validationState, 'submission_state' => $state, 'statement_status' => $s->status, 'content_state' => $contentValid ? 'Valid' : 'Perlu diperiksa', 'period_state' => $periodState, 'period_missing' => $missingPeriod && $s->status !== 'superseded',
                'poll_submission' => $s->status === 'draft' && $score['validation_percent'] === 100 && ! $blocked && config('parsing.auto_submit_on_valid', true) && $run->completed_at?->gt(now('UTC')->subMinute())]);
        } catch (\Throwable) {
            return array_replace($base, ['validation_state' => 'Bukti sumber perlu diperiksa', 'submission_state' => 'Ditahan: integritas belum terverifikasi']);
        }
    }
}
