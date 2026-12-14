<?php

namespace App\Services\Parsing;

use App\Models\{ApprovedStatementSnapshot, BankStatement, StatementApproval, User};
use App\Services\{AccessControl, AuditTrailService, TestingWorkflowAccess};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only workflow receipts. Financial permissions and transitions stay in StatementWorkflow. */
class StatementWorkflowView
{
    public function forImports(User $actor, Collection $imports, ?BankStatement $selected = null): array
    {
        $access = app(AccessControl::class);
        $allowed = $access->companyIds($actor, 'bank.statement.view');
        $imports = $imports->filter(fn ($i) => in_array($i->company_id, $allowed, true))->keyBy('id');
        $ranked = DB::table('bank_statements')->whereIn('statement_import_id', $imports->keys())
            ->selectRaw("id, ROW_NUMBER() OVER (PARTITION BY statement_import_id ORDER BY CASE WHEN status = 'superseded' THEN 1 ELSE 0 END, created_at DESC, id DESC) AS workflow_rank");
        $currentIds = DB::query()->fromSub($ranked, 'workflow_latest')->where('workflow_rank', 1)->select('id');
        $statements = BankStatement::whereIn('statement_import_id', $imports->keys())
            ->where(fn ($q) => $q->whereIn('id', $currentIds)->when($selected, fn ($q) => $q->orWhereKey($selected->id)))
            ->orderByRaw("CASE WHEN status = 'superseded' THEN 1 ELSE 0 END")->orderByDesc('created_at')
            ->get(['id', 'statement_import_id', 'company_id', 'bank_account_id', 'environment', 'status', 'version', 'source_checksum', 'evidence_status', 'maker_id', 'reviewer_id', 'approver_id']);
        $statements = $statements->filter(function ($s) use ($imports) {
            $i = $imports->get($s->statement_import_id);
            return $i && $i->company_id === $s->company_id && $i->bank_account_id === $s->bank_account_id && $i->environment === $s->environment;
        });
        $receipts = StatementApproval::whereIn('bank_statement_id', $statements->pluck('id'))->get()->groupBy('bank_statement_id');
        $snapshots = ApprovedStatementSnapshot::whereIn('bank_statement_id', $statements->pluck('id'))
            ->get(['id', 'bank_statement_id', 'company_id', 'bank_account_id', 'environment', 'version', 'source_checksum', 'content_hash', 'maker_id', 'reviewer_id', 'approver_id'])->keyBy('bank_statement_id');
        $auditRows = DB::table('audit_events')->whereIn('entity_id', $receipts->flatten()->pluck('id')->merge($snapshots->pluck('id')))->get()->keyBy('entity_id');
        $names = User::whereIn('id', $statements->pluck('maker_id')->merge($receipts->flatten()->pluck('actor_id')))->pluck('name', 'id');
        $render = fn ($s, $i) => $this->summary($actor, $s, $i, $receipts->get($s?->id, collect()), $snapshots->get($s?->id), $auditRows, $names);
        $byImport = $statements->groupBy('statement_import_id')->map->first();
        $history = $imports->map(fn ($i) => $render($byImport->get($i->id), $i));
        $selectedRow = $selected ? $statements->firstWhere('id', $selected->id) : null;

        return ['imports' => $history->all(), 'selected' => $selectedRow ? $render($selectedRow, $imports->get($selectedRow->statement_import_id)) : null];
    }

    private function signed(object $event, string $action, int $actor, int $company, int $version, string $hash): bool
    {
        try {
            $data = json_decode($event->after_data ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            return $event->module === 'statements' && $event->action === $action && $event->actor_id === $actor && $event->company_id === $company
                && ($data['version'] ?? null) === $version && ($data['checksum'] ?? null) === $hash
                && app(AuditTrailService::class)->authenticateRecord($event);
        } catch (\Throwable) { return false; }
    }

    private function summary(User $actor, ?BankStatement $s, $import, Collection $receipts, $snapshot, Collection $audits, Collection $names): array
    {
        $state = $s?->status ?? 'unprocessed';
        $steps = [];
        $required = match ($state) { 'submitted' => 1, 'reviewed' => 2, 'approved' => 3, default => 0 };
        $chain = true;
        foreach (['submitted' => ['Pengajuan review', 'maker_id'], 'reviewed' => ['Review bukti', 'reviewer_id'], 'approved' => ['Approval untuk rekonsiliasi', 'approver_id']] as $stage => [$title, $field]) {
            $index = count($steps);
            $version = $s ? $s->version - $required + $index + 1 : 0;
            $receipt = $receipts->first(fn ($r) => $r->action === $stage && $r->version === $version && $r->actor_id === $s?->{$field} && $r->source_checksum === $s?->source_checksum);
            $event = $receipt ? $audits->get($receipt->id) : null;
            $done = $index < $required && $chain && $event && $this->signed($event, 'statement.'.$stage, $receipt->actor_id, $s->company_id, $version, $s->source_checksum);
            if ($stage === 'approved' && $done) {
                $snapshotEvent = $snapshot ? $audits->get($snapshot->id) : null;
                $done = $snapshot && $snapshotEvent && $snapshot->version === $s->version
                    && $snapshot->company_id === $s->company_id && $snapshot->bank_account_id === $s->bank_account_id && $snapshot->environment === $s->environment
                    && $snapshot->source_checksum === $s->source_checksum && $snapshot->maker_id === $s->maker_id
                    && $snapshot->reviewer_id === $s->reviewer_id && $snapshot->approver_id === $s->approver_id
                    && $this->signed($snapshotEvent, 'statement.snapshot_completed', $s->approver_id, $s->company_id, $s->version, $snapshot->content_hash);
            }
            if ($index < $required) { $chain = $chain && $done; }
            $steps[] = ['title' => $title, 'done' => (bool) $done, 'actor' => $done ? ($names[$receipt->actor_id] ?? 'Pengguna tercatat') : null,
                'time' => $done ? CarbonImmutable::parse($event->occurred_at, 'UTC')->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null];
        }
        if (! $chain) { $state = 'unverified'; }
        $label = match ($state) {
            'submitted' => 'Menunggu review', 'reviewed' => 'Menunggu approval', 'approved' => 'Disetujui untuk rekonsiliasi',
            'changes_requested' => 'Perlu perbaikan', 'superseded' => 'Arsip versi lama', 'unverified' => 'Status perlu diverifikasi',
            'draft' => 'Belum diajukan', default => 'Belum siap review',
        };
        $next = match ($state) {
            'submitted' => 'Reviewer memeriksa bukti sumber, lalu memilih Review Bukti.',
            'reviewed' => 'Review sudah selesai. Menunggu approver menyetujui dokumen untuk rekonsiliasi.',
            'approved' => 'Review dan approval selesai. Snapshot persetujuan tersimpan; dokumen dapat digunakan pada proses rekonsiliasi.',
            'changes_requested' => 'Dokumen dikembalikan. Maker perlu memperbaiki dan mengajukan review kembali.',
            'superseded' => 'Ini arsip hasil lama. Buka hasil terbaru dari Riwayat untuk melihat status yang berlaku.',
            'unverified' => 'Bukti tahap atau snapshot belum dapat diautentikasi. Periksa riwayat sebelum mengambil tindakan.',
            'draft' => $s->evidence_status === 'validated_source' ? 'Dokumen belum diajukan. Maker dapat mengajukan setelah pemeriksaan sumber lengkap.' : 'Lengkapi validasi sumber sebelum mengajukan review.',
            default => 'Selesaikan pemeriksaan keamanan dan parsing untuk memulai review.',
        };
        if (in_array($state, ['submitted', 'reviewed'], true)) {
            $permission = $state === 'submitted' ? 'bank.statement.review' : 'bank.statement.approve';
            $others = $state === 'submitted' ? [$s->maker_id] : [$s->maker_id, $s->reviewer_id];
            if (app(TestingWorkflowAccess::class)->overlaps($actor, $s->environment, $s->company_id, $others)) {
                $next .= $state === 'submitted' ? ' Gunakan akun reviewer yang berbeda dari maker.' : ' Gunakan approver yang berbeda dari maker dan reviewer.';
            } elseif (! app(AccessControl::class)->allows($actor, $permission, $s->company_id)) {
                $next .= ' Akun Anda dapat memantau status; tindakan berikutnya memerlukan hak akses yang sesuai.';
            }
        }
        return ['state' => $state, 'label' => $label, 'tone' => match ($state) { 'approved' => 'success', 'reviewed' => 'info', 'unverified', 'changes_requested' => 'danger', 'submitted' => 'warning', default => 'neutral' },
            'steps' => $steps, 'next' => $next, 'statement_id' => $s?->id, 'version' => $s?->version,
            'review_label' => $steps[1]['done'] ? 'Sudah direview' : 'Belum direview', 'approval_label' => $steps[2]['done'] ? 'Approval tercatat' : 'Belum disetujui',
            'import_id' => $import->id, 'environment' => $import->environment];
    }
}
