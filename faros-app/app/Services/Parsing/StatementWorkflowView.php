<?php

namespace App\Services\Parsing;

use App\Models\{ApprovedStatementSnapshot, BankStatement, StatementApproval, User};
use App\Services\{AccessControl, AuditTrailService, WorkflowIndependence};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only workflow receipts. Financial permissions and transitions stay in StatementWorkflow. */
class StatementWorkflowView
{
    public const QUEUES = [
        'mine' => 'Untuk saya',
        'review' => 'Menunggu review',
        'approval' => 'Menunggu approval',
    ];

    public const HISTORY_STAGES = ['approved', 'all'];

    public static function currentFirst(Builder $statements): Builder
    {
        return $statements->orderByRaw("CASE WHEN bank_statements.status = 'superseded' THEN 1 ELSE 0 END")
            ->latest('bank_statements.created_at')->orderByDesc('bank_statements.id');
    }

    private function currentForImport(): Builder
    {
        $latest = self::currentFirst(BankStatement::query()
            ->whereColumn('bank_statements.statement_import_id', 'statement_imports.id')
            ->whereColumn('bank_statements.company_id', 'statement_imports.company_id')
            ->whereColumn('bank_statements.bank_account_id', 'statement_imports.bank_account_id')
            ->whereColumn('bank_statements.environment', 'statement_imports.environment'))
            ->select('bank_statements.id')->limit(1)->toBase();
        return BankStatement::query()->selectRaw('1')->where('bank_statements.id', '=', $latest);
    }

    public function filterInbox(Builder $imports): void
    {
        $imports->whereNotExists($this->currentForImport()->whereIn('bank_statements.status', ['submitted', 'reviewed', 'approved'])->toBase());
    }

    public function filterApproved(Builder $imports): void
    {
        $imports->whereExists($this->currentForImport()->where('bank_statements.status', 'approved')->toBase());
    }

    public function filterPeriod(Builder $imports, string $from, string $to): void
    {
        $statement = $this->currentForImport()->whereNotNull('period_start')->whereNotNull('period_end');
        $start = CarbonImmutable::parse($from, 'Asia/Jakarta')->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, 'Asia/Jakarta')->startOfDay()->addDay()->utc();
        $imports->where(fn (Builder $q) => $q
            ->whereExists((clone $statement)->where('period_start', '<=', $to)->where('period_end', '>=', $from)->toBase())
            ->orWhere(fn (Builder $files) => $files->whereNotExists($statement->toBase())
                ->where('statement_imports.created_at', '>=', $start)->where('statement_imports.created_at', '<', $end)));
    }

    public function filterQueue(Builder $imports, User $actor, string $queue): void
    {
        $current = $this->currentForImport();
        if ($queue === 'mine') {
            $access = app(AccessControl::class);
            $review = $access->companyIds($actor, 'bank.statement.review');
            $approve = $access->companyIds($actor, 'bank.statement.approve');
            $imports->whereIn('statement_imports.scan_status', \App\Support\MalwareScanPolicy::acceptedStatuses())
                ->whereNotExists(fn ($runs) => $runs->selectRaw('1')->from('statement_parse_runs')
                    ->whereColumn('statement_parse_runs.statement_import_id', 'statement_imports.id')
                    ->whereIn('statement_parse_runs.status', ['queued', 'running']));
            $current->where('bank_statements.evidence_status', 'validated_source')
                ->where(function ($actions) use ($actor, $review, $approve) {
                    $actions->where(fn ($q) => $q->where('bank_statements.status', 'submitted')
                            ->whereIn('bank_statements.company_id', $review)->where('bank_statements.maker_id', '!=', $actor->id))
                        ->orWhere(fn ($q) => $q->where('bank_statements.status', 'reviewed')
                            ->whereIn('bank_statements.company_id', $approve)->where('bank_statements.maker_id', '!=', $actor->id)
                            ->where('bank_statements.reviewer_id', '!=', $actor->id));
                });
        } else {
            $current->where('bank_statements.status', match ($queue) {
                'review' => 'submitted',
                'approval' => 'reviewed',
            });
        }

        $imports->whereExists($current->toBase());
    }

    public function forImports(User $actor, Collection $imports, ?BankStatement $selected = null): array
    {
        $access = app(AccessControl::class);
        $allowed = $access->companyIds($actor, 'bank.statement.view');
        $imports = $imports->filter(fn ($i) => in_array($i->company_id, $allowed, true))->keyBy('id');
        $ranked = BankStatement::whereIn('statement_import_id', $imports->keys())
            ->selectRaw("id, ROW_NUMBER() OVER (PARTITION BY statement_import_id ORDER BY CASE WHEN status = 'superseded' THEN 1 ELSE 0 END, created_at DESC, id DESC) AS workflow_rank")->toBase();
        $currentIds = DB::query()->fromSub($ranked, 'workflow_latest')->where('workflow_rank', 1)->select('id');
        $statements = self::currentFirst(BankStatement::whereIn('statement_import_id', $imports->keys())
            ->where(fn ($q) => $q->whereIn('id', $currentIds)->when($selected, fn ($q) => $q->orWhereKey($selected->id))))
            ->get(['id', 'statement_import_id', 'company_id', 'bank_account_id', 'environment', 'status', 'version', 'source_checksum', 'evidence_status', 'maker_id', 'reviewer_id', 'approver_id']);
        $statements = $statements->filter(function ($s) use ($imports) {
            $i = $imports->get($s->statement_import_id);
            return $i && $i->company_id === $s->company_id && $i->bank_account_id === $s->bank_account_id && $i->environment === $s->environment;
        });
        $receipts = StatementApproval::whereIn('bank_statement_id', $statements->pluck('id'))->get()->groupBy('bank_statement_id');
        $snapshots = ApprovedStatementSnapshot::whereIn('bank_statement_id', $statements->pluck('id'))
            ->get(['id', 'bank_statement_id', 'company_id', 'bank_account_id', 'environment', 'version', 'source_checksum', 'content_hash', 'maker_id', 'reviewer_id', 'approver_id'])->keyBy('bank_statement_id');
        $auditRows = app(\App\Services\AuditReadIndex::class)->prefer(DB::table('audit_events'), 'audit_entity_action_sequence')
            ->whereIn('entity_id', $receipts->flatten()->pluck('id')->merge($snapshots->pluck('id')))
            ->orderBy('sequence')->get()->keyBy('entity_id');
        $names = User::whereIn('id', $statements->pluck('maker_id')->merge($receipts->flatten()->pluck('actor_id')))->pluck('name', 'id');
        $render = fn ($s, $i) => $this->summary($actor, $s, $i, $receipts->get($s?->id, collect()), $snapshots->get($s?->id), $auditRows, $names);
        $byImport = $statements->groupBy('statement_import_id')->map->first();
        $history = $imports->map(fn ($i) => $render($byImport->get($i->id), $i));
        $selectedRow = $selected ? $statements->firstWhere('id', $selected->id) : null;
        $selection = $selectedRow ? $render($selectedRow, $imports->get($selectedRow->statement_import_id)) : null;
        if ($selection && $selection['action'] === null && in_array($selection['state'], ['submitted', 'reviewed'], true)) {
            $approving = $selection['state'] === 'reviewed';
            $missingCompanyApproval = $approving
                && ! app(WorkflowIndependence::class)->overlaps($actor, [$selectedRow->maker_id, $selectedRow->reviewer_id])
                && in_array('bank.statement.approve', $access->permissionCodes($actor), true)
                && ! $access->allows($actor, 'bank.statement.approve', $selectedRow->company_id);
            $selection['blocker'] = $missingCompanyApproval
                ? 'Izin approval perusahaan ini belum aktif untuk akun Anda.'
                : $this->missingOperator($selectedRow, $approving);
        }

        return ['imports' => $history->all(), 'selected' => $selection];
    }

    private function missingOperator(BankStatement $statement, bool $approving): ?string
    {
        $company = $statement->company_id;
        $permission = $approving ? 'bank.statement.approve' : 'bank.statement.review';
        $exclude = $approving ? [$statement->maker_id, $statement->reviewer_id] : [$statement->maker_id];
        $grants = DB::table('user_company_access')->where('company_id', $company)->where('can_view', true)
            ->when($approving, fn ($query) => $query->where('can_approve', true))->select('user_id');
        $candidates = User::whereIn('id', $grants)->where('is_active', true)
            ->whereNotIn('id', array_filter($exclude))->get(['id']);
        $access = app(AccessControl::class);
        if ($candidates->contains(fn (User $user) => $access->allows($user, 'bank.statement.view', $company)
            && $access->allows($user, $permission, $company))) {
            return null;
        }

        return $approving
            ? 'Perusahaan ini memerlukan approver aktif yang berbeda dari pengunggah dan reviewer.'
            : 'Perusahaan ini memerlukan reviewer aktif yang berbeda dari pengunggah.';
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
        $action = null;
        if (in_array($state, ['submitted', 'reviewed'], true)) {
            $permission = $state === 'submitted' ? 'bank.statement.review' : 'bank.statement.approve';
            $others = $state === 'submitted' ? [$s->maker_id] : [$s->maker_id, $s->reviewer_id];
            if (app(WorkflowIndependence::class)->overlaps($actor, $others)) {
                $next .= $state === 'submitted' ? ' Gunakan akun reviewer yang berbeda dari maker.' : ' Gunakan approver yang berbeda dari maker dan reviewer.';
            } elseif (! app(AccessControl::class)->allows($actor, $permission, $s->company_id)) {
                $next .= ' Akun Anda dapat memantau status; tindakan berikutnya memerlukan hak akses yang sesuai.';
            } elseif ($import->hasAcceptedSecurity() && $s->evidence_status === 'validated_source') {
                $action = $state === 'submitted' ? 'review' : 'approve';
            }
        } elseif (in_array($state, ['draft', 'changes_requested'], true) && $s->maker_id === $actor->id
            && $import->hasAcceptedSecurity() && $s->evidence_status === 'validated_source'
            && app(AccessControl::class)->allows($actor, 'bank.statement.upload', $s->company_id)) {
            $action = 'submit';
        }
        return ['state' => $state, 'label' => $label, 'tone' => match ($state) { 'approved' => 'success', 'reviewed' => 'info', 'unverified', 'changes_requested' => 'danger', 'submitted' => 'warning', default => 'neutral' },
            'steps' => $steps, 'next' => $next, 'action' => $action, 'statement_id' => $s?->id, 'version' => $s?->version,
            'review_label' => $steps[1]['done'] ? 'Sudah direview' : 'Belum direview', 'approval_label' => $steps[2]['done'] ? 'Approval tercatat' : 'Belum disetujui',
            'import_id' => $import->id, 'environment' => $import->environment];
    }
}
