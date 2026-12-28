<?php

namespace App\Services\Reporting;

use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\ManagementReport;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApSourceSettlement;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\BankBalanceOverview;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\DashboardBankProgress;
use App\Services\Reconciliation\DashboardDocumentPortfolio;
use App\Services\Reconciliation\DocumentAnalysisResults;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal;
use App\Support\InlineDisplayRead;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Internal monthly sign-off. Does not approve financial evidence, lock transactions or close SAP. */
class MonthlyClosing
{
    public const KIND = 'monthly_closing';

    public const CHECK_KIND = 'monthly_closing_check';

    public const APPROVALS = ['bank.match.approve', 'ar.approve', 'ap.approve'];

    public function canClose(User $actor, int $company): bool
    {
        foreach (self::APPROVALS as $permission) {
            if (! app(AccessControl::class)->allows($actor, $permission, $company)) {
                return false;
            }
        }

        return true;
    }

    public function check(User $actor, array $input): array
    {
        // A BU sign-off must include every source/control in that BU, not a narrowed report filter.
        unset($input['source_id']);
        $input['ar_control'] = $input['ap_control'] = null;
        $p = app(ManagementReports::class)->parameters($actor, $input);
        if (count($p['company_ids']) !== 1) {
            throw new DomainException('Pilih satu BU pada filter perusahaan untuk memeriksa closing.');
        }
        $month = C::parse($p['cutoff'], 'Asia/Jakarta');
        $p['period_start'] = $month->startOfMonth()->toDateString();
        $end = $month->endOfMonth()->toDateString();
        $today = C::now('Asia/Jakarta')->toDateString();
        $p['cutoff'] = min($end, $today);

        return app(BankDisplayReadScope::class)->run(function () use ($actor, $p, $end, $today) {
            $portfolio = InlineDisplayRead::run(fn () => app(DashboardDocumentPortfolio::class)->read($actor, $this->portfolioInput($p), prepare: false));
            $findings = app(OperationalFindings::class)->read($actor, $p, $portfolio, includeClosingBalances: true);
            $progress = app(DashboardBankProgress::class)->read($actor, $p, details: true);
            $sources = SapDataSource::where('company_id', $p['company_ids'][0])->where('environment', $p['environment'])
                ->where('is_active', true)->orderBy('id')->get(['id', 'company_db', 'version'])->toArray();
            $banks = $findings['banks'];
            $accounts = array_column($banks, 'account_id');
            $accountVersions = BankAccount::whereIn('id', $accounts)->orderBy('id')
                ->get(['id', 'version', 'sap_data_source_id'])->toArray();
            $transactions = BankTransaction::where('company_id', $p['company_ids'][0])->where('environment', $p['environment'])
                ->where('currency_code', $p['currency'])->whereIn('bank_account_id', $accounts)
                ->whereBetween('transaction_date', [$p['period_start'], $p['cutoff']]);
            $count = (clone $transactions)->count();
            if ($count > 10000) {
                throw new DomainException('Periode melebihi batas 10.000 mutasi untuk pemeriksaan closing.');
            }
            $states = BankMatchCurrent::whereIn('bank_transaction_id', (clone $transactions)->select('id'))
                ->where('company_id', $p['company_ids'][0])->where('environment', $p['environment'])
                ->orderBy('bank_transaction_id')->get(['bank_transaction_id', 'content_hash', 'version'])->toArray();
            [$balances, $movements] = $this->bankBalances($actor, $p, $banks, $sources);
            foreach ($banks as &$bank) {
                unset($bank['at_cutoff']);
            }
            unset($bank);
            $evidence = ['policy' => 'internal-closing-v1', 'parameters' => $p, 'month_end' => $end,
                'sources' => $sources, 'banks' => $banks, 'bank_progress' => $progress, 'portfolio_scope' => 'all_invoices_at_cutoff',
                'bank_transactions' => $count, 'bank_states' => $states, 'account_versions' => $accountVersions,
                'portfolio' => array_map(fn ($module) => array_intersect_key($module, array_flip([
                    'status', 'scope_complete', 'enabled', 'expected_sources', 'verified_sources', 'runs',
                    'source_summaries', 'unknown', 'closed_unmatched', 'discrepancy', 'strict_unknown', 'issues',
                ])), $portfolio), 'bank_balances' => $balances, 'bank_movements' => $movements];
            $checks = $this->evaluate($evidence, $today);
            $fingerprint = $this->fingerprint($evidence);
            $latest = ManagementReport::where('report_kind', self::KIND)->where('environment', $p['environment'])
                ->where('currency_code', $p['currency'])->where('period_start', $p['period_start'])
                ->whereJsonContains('member_company_ids', $p['company_ids'][0])->orderByDesc('captured_at')->orderByDesc('id')->first();
            $previous = $latest ? app(ManagementReports::class)->open($actor, $latest->id) : null;
            $unchanged = $previous && $this->matchesPrevious($previous['closing'], $evidence);
            $history = ManagementReport::whereIn('report_kind', [self::KIND, self::CHECK_KIND])
                ->where('environment', $p['environment'])->where('currency_code', $p['currency'])->where('period_start', $p['period_start'])
                ->whereJsonContains('member_company_ids', $p['company_ids'][0])->orderByDesc('captured_at')->orderByDesc('id')
                ->limit(10)->get(['id', 'report_kind', 'creator_id', 'captured_at'])->toArray();

            return ['parameters' => $p, 'month_end' => $end, 'checks' => $checks, 'evidence' => $evidence,
                'workpaper' => $this->workpaper($evidence), 'history' => $history,
                'can_export' => app(AccessControl::class)->allows($actor, 'reports.export', $p['company_ids'][0]),
                'can_capture' => app(AccessControl::class)->allows($actor, 'reports.capture', $p['company_ids'][0]),
                'can_sync' => app(AccessControl::class)->allows($actor, 'sap.view', $p['company_ids'][0]),
                'can_analyze' => ['ar' => app(AccessControl::class)->allows($actor, 'ar.reconcile', $p['company_ids'][0]),
                    'ap' => app(AccessControl::class)->allows($actor, 'ap.reconcile', $p['company_ids'][0])],
                'checked_at' => C::now('UTC')->format('Y-m-d H:i:s.u'),
                'actor_name' => $actor->name,
                'company_code' => Company::findOrFail($p['company_ids'][0])->company_code,
                'record_type' => 'live',
                'fingerprint' => $fingerprint, 'ready' => ! in_array(false, array_column($checks, 'passed'), true),
                'previous' => $previous, 'previous_id' => $latest?->id,
                'status' => $previous ? ($unchanged ? 'Sudah ditutup' : 'Perlu diperiksa ulang') : 'Belum ditutup',
                'unchanged' => (bool) $unchanged, 'can_close' => $this->canClose($actor, $p['company_ids'][0])];
        });
    }

    private function bankBalances(User $actor, array $p, array $banks, array $sources): array
    {
        $sourceById = array_column($sources, null, 'id');
        $ledgerBySource = [];
        $balances = $movements = [];
        foreach ($banks as $bank) {
            $sourceId = $bank['source_id'] ?? null;
            $source = $sourceId === null ? null : ($sourceById[$sourceId] ?? null);
            if ($source && ! array_key_exists($sourceId, $ledgerBySource)) {
                $ledgerBySource[$sourceId] = ['snapshot_id' => null, 'rows' => [], 'reason' => 'Snapshot SAP belum mencakup tanggal saldo.'];
                $snapshot = SapSnapshot::where('company_id', $p['company_ids'][0])->where('sap_data_source_id', $sourceId)
                    ->where('company_db', $source['company_db'])->where('environment', $p['environment'])
                    ->where('period_start', '<=', $p['cutoff'])->where('period_end', '>=', $p['cutoff'])
                    ->withRequiredObjects(['ChartOfAccounts', 'JournalEntries'])->inPublicationOrder()->first();
                if ($snapshot) {
                    $ledgerBySource[$sourceId]['snapshot_id'] = $snapshot->id;
                    try {
                        $overview = InlineDisplayRead::cached(fn () => app(BankBalanceOverview::class)
                            ->read($actor, $snapshot->id, $snapshot->period_end, $p['cutoff'], currencyCode: $p['currency'], movementFrom: $p['period_start']));
                        $ledgerBySource[$sourceId]['rows'] = array_column($overview['groups'][0]['rows'] ?? [], null, 'id');
                        $ledgerBySource[$sourceId]['reason'] = 'Saldo SAP GL belum tersedia. Periksa bukti di Bank-to-GL.';
                    } catch (DomainException) {
                        $ledgerBySource[$sourceId]['reason'] = 'Bukti SAP pada tanggal saldo belum dapat diverifikasi.';
                    }
                }
            }
            $ledger = $source ? $ledgerBySource[$sourceId] : [];
            $row = $ledger['rows'][$bank['account_id']] ?? [];
            $bankAmount = $bank['at_cutoff']['bank'] ?? null;
            $gl = empty($row['shared_coa']) ? ($row['gl_balance'] ?? null) : null;
            $movements[$bank['account_id']] = [
                'bank' => $bank['at_cutoff']['movement'] ?? null,
                'gl' => $gl !== null ? ($row['gl_movement'] ?? null) : null,
            ];
            $balances[$bank['account_id']] = [
                'date' => $p['cutoff'], 'bank' => $bankAmount, 'gl' => $gl,
                'statement_id' => $bank['at_cutoff']['statement_id'] ?? null, 'snapshot_id' => $ledger['snapshot_id'] ?? null,
                'bank_note' => $bankAmount === null ? 'Saldo rekening koran yang disetujui pada tanggal ini belum tersedia.' : null,
                'gl_note' => match (true) {
                    $gl !== null => null,
                    ! $source => 'Pemetaan sumber SAP belum valid.',
                    empty($bank['gl_account']) => 'Akun GL belum dipetakan.',
                    ! empty($row['shared_coa']) => 'Akun GL dipakai beberapa rekening.',
                    default => $ledger['reason'],
                },
            ];
        }

        return [$balances, $movements];
    }

    /** Derive display/export details from the captured evidence. */
    public function workpaper(array $evidence): array
    {
        $banks = $documents = [];
        foreach ($evidence['banks'] as $bank) {
            $progress = $evidence['bank_progress']['accounts'][$bank['account_id']] ?? [];
            $balance = ($evidence['bank_balances'][$bank['account_id']] ?? []) + [
                'date' => $evidence['parameters']['cutoff'], 'bank' => null, 'gl' => null, 'statement_id' => null,
                'snapshot_id' => null, 'bank_note' => 'Rincian saldo belum tercatat.', 'gl_note' => null,
            ];
            $balance['difference'] = $balance['bank'] !== null && $balance['gl'] !== null
                ? Decimal::sub($balance['bank'], $balance['gl']) : null;
            $balance['status'] = $balance['difference'] === null ? 'Belum bisa dibandingkan' : match (Decimal::cmp($balance['difference'], '0')) {
                0 => 'Seimbang', 1 => 'Saldo bank lebih tinggi', -1 => 'Saldo bank lebih rendah',
            };
            $movement = $evidence['bank_movements'][$bank['account_id']] ?? null;
            $bridge = [];
            foreach (['opening' => 'Saldo awal', 'in' => 'Mutasi masuk', 'out' => 'Mutasi keluar', 'net' => 'Mutasi neto', 'closing' => 'Saldo akhir'] as $key => $label) {
                $left = $key === 'closing' ? $balance['bank'] : ($movement['bank'][$key] ?? null);
                $right = $key === 'closing' ? $balance['gl'] : ($movement['gl'][$key] ?? null);
                $bridge[$key] = ['label' => $label, 'bank' => $left, 'gl' => $right,
                    'effect' => $left === null || $right === null ? null : ($key === 'out' ? Decimal::sub($right, $left) : Decimal::sub($left, $right))];
            }
            $notes = $movement === null ? ['Pembentuk selisih belum tercatat pada pemeriksaan ini.'] : array_values(array_filter([
                $movement['bank'] === null ? 'Rangkaian saldo rekening koran untuk periode ini belum bisa dibuktikan.' : null,
                match (true) {
                    $movement['gl'] === null => 'Bukti saldo awal atau mutasi SAP GL belum mencakup periode ini.',
                    $movement['gl']['in'] === null => 'Mutasi neto SAP GL terbukti. Rincian arus masuk dan keluar masih memerlukan baris jurnal.',
                    default => null,
                },
            ]));
            $banks[] = $bank + ['label' => 'Rekening #'.$bank['account_id'], 'periods' => [], 'missing_periods' => [],
                'total' => $progress['total'] ?? null, 'matched' => $progress['matched'] ?? null, 'pending' => $progress['pending'] ?? null,
                'balance' => $balance, 'bridge' => $bridge, 'bridge_notes' => $notes];
        }
        foreach (['ar', 'ap'] as $module) {
            $portfolio = $evidence['portfolio'][$module] ?? [];
            foreach ($evidence['sources'] as $source) {
                $summary = $portfolio['source_summaries'][$source['id']] ?? null;
                $documents[] = ['module' => $module, 'source_id' => $source['id'], 'company_db' => $source['company_db'],
                    'available' => $summary !== null, 'snapshot_id' => $summary['snapshot_id'] ?? null,
                    'controls' => $summary['controls'] ?? [], 'documents' => $summary['documents'] ?? null,
                    'open_amount' => $summary['amount'] ?? null, 'open_count' => $summary['open_count'] ?? null,
                    'closed_unmatched' => $summary['closed_unmatched'] ?? null, 'unknown' => $summary['unknown'] ?? null,
                    'discrepancy' => $summary['discrepancy'] ?? null,
                    'issues' => $portfolio['issues'] ?? [],
                    'runs' => array_values(array_filter($portfolio['runs'] ?? [], fn ($run) => $run['source_id'] === $source['id']))];
            }
        }

        return ['banks' => $banks, 'documents' => $documents];
    }

    public function fromSnapshot(array $payload, string $id): array
    {
        $record = $payload['closing'];
        $closed = ($record['record_type'] ?? 'closed') === 'closed';

        return ['parameters' => $payload['parameters'], 'month_end' => $record['month_end'] ?? C::parse($payload['parameters']['cutoff'])->endOfMonth()->toDateString(),
            'company_code' => $payload['companies'][0]['company_code'] ?? 'BU #'.$payload['parameters']['company_ids'][0],
            'record_type' => $closed ? 'closed' : 'check',
            'checks' => $record['checks'], 'evidence' => $record['evidence'], 'fingerprint' => $record['fingerprint'],
            'ready' => $record['ready'] ?? ! in_array(false, array_column($record['checks'], 'passed'), true),
            'status' => $closed ? 'Catatan penutupan tersimpan' : 'Pemeriksaan tersimpan',
            'previous' => $payload, 'previous_id' => $id, 'can_close' => false, 'can_capture' => false, 'can_export' => false,
            'can_analyze' => ['ar' => false, 'ap' => false], 'unchanged' => true,
            'history' => [], 'workpaper' => $this->workpaper($record['evidence']),
            'notes' => $record['notes'], 'actor_name' => $record['actor_name'], 'checked_at' => $payload['captured_at']];
    }

    /** Rules deliberately allow known Open balances to carry forward; uncertain evidence blocks sign-off. */
    public function portfolioInput(array $parameters): array
    {
        // Opening receivables/payables from older invoice months remain part of month-end balances.
        unset($parameters['period_start']);

        return $parameters;
    }

    public function evaluate(array $evidence, string $today): array
    {
        $banks = $evidence['banks'];
        $progress = $evidence['bank_progress'];
        $gaps = count(array_filter($banks, fn ($bank) => empty($bank['period_covered']) || ! empty($bank['reason'])));
        $total = $evidence['bank_transactions'];
        $checks = [
            ['module' => 'scope', 'label' => 'Bulan selesai', 'passed' => $evidence['month_end'] < $today,
                'detail' => 'Periode bulanan berakhir '.$evidence['month_end'].'.'],
            ['module' => 'bank', 'label' => 'Rekening koran disetujui', 'passed' => count($banks) > 0 && $gaps === 0,
                'detail' => count($banks) ? $gaps.' dari '.count($banks).' rekening perlu dilengkapi.' : 'Belum ada rekening aktif dalam cakupan mata uang ini.'],
            ['module' => 'bank', 'label' => 'Pasangan mutasi bank',
                'passed' => $total === 0 || ($progress['total'] === $total && $progress['done'] === $total),
                'detail' => ($progress['done'] ?? 0).' dari '.$total.' mutasi Matched. Approval kas tetap terpisah.'],
        ];
        foreach (['ar', 'ap'] as $module) {
            $p = $evidence['portfolio'][$module] ?? [];
            $uncertain = ($p['unknown'] ?? 0) + ($p['closed_unmatched'] ?? 0) + ($p['discrepancy'] ?? 0);
            $complete = ! empty($p['scope_complete']) && ! empty($p['enabled']) && empty($p['issues'])
                && ($p['expected_sources'] ?? 0) > 0 && $p['expected_sources'] === $p['verified_sources'];
            $checks[] = ['module' => $module, 'label' => 'Bukti '.strtoupper($module), 'passed' => $complete && $uncertain === 0,
                'detail' => ! $complete ? 'Analisis saldo seluruh invoice pada cut-off belum lengkap, termasuk invoice lama.'
                    : ($uncertain ? $uncertain.' catatan saldo, selisih atau Closed perlu diperiksa.' : 'Saldo dan relasi terverifikasi. Invoice Open boleh diteruskan ke bulan berikutnya.')];
        }

        return $checks;
    }

    public function fingerprint(array $evidence): string
    {
        // Display preferences do not change the monthly financial evidence.
        unset($evidence['parameters']['sla_hours'], $evidence['parameters']['ar_control'], $evidence['parameters']['ap_control']);

        return hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
    }

    public function matchesPrevious(array $record, array $currentEvidence): bool
    {
        foreach (['bank_balances', 'bank_movements'] as $detail) {
            if (! array_key_exists($detail, $record['evidence'])) {
                unset($currentEvidence[$detail]);
            }
        }

        return hash_equals($record['fingerprint'], $this->fingerprint($currentEvidence));
    }

    public function assertClosable(array $check, string $expected): void
    {
        if (! hash_equals($check['fingerprint'], $expected)) {
            throw new DomainException('Bukti berubah. Tekan Periksa Closing sebelum menutup periode.');
        }
        if (! $check['ready']) {
            throw new DomainException('Closing belum siap. Lengkapi alasan pada hasil pemeriksaan.');
        }
    }

    public function close(User $actor, array $input, string $expected, string $key, string $notes): ManagementReport
    {
        $notes = trim($notes);
        Validator::make(compact('key', 'expected', 'notes'), ['key' => 'required|uuid',
            'expected' => 'required|regex:/^[a-f0-9]{64}$/D', 'notes' => 'required|string|max:1000'])->validate();
        $p = app(ManagementReports::class)->parameters($actor, $input);
        if (count($p['company_ids']) !== 1) {
            throw new DomainException('Pilih satu BU untuk closing.');
        }
        foreach (self::APPROVALS as $permission) {
            app(AccessControl::class)->authorize($actor, $permission, $p['company_ids'][0]);
        }

        return DB::transaction(function () use ($actor, $input, $p, $expected, $key, $notes) {
            app(ManagementReports::class)->scope($actor, $p['company_ids'], lock: true);
            foreach (self::APPROVALS as $permission) {
                app(AccessControl::class)->lockForMutation($actor, $permission, $p['company_ids'][0]);
            }
            $requestKey = hash('sha256', 'monthly-closing:'.$key);
            if ($old = ManagementReport::where('creator_id', $actor->id)->where('request_key', $requestKey)->first()) {
                $saved = app(ManagementReports::class)->open($actor, $old->id);
                if ($old->report_kind !== self::KIND || $saved['parameters']['company_ids'] !== $p['company_ids']
                    || $saved['parameters']['environment'] !== $p['environment'] || $saved['parameters']['currency'] !== $p['currency']
                    || substr($saved['parameters']['cutoff'], 0, 7) !== substr($p['cutoff'], 0, 7)
                    || $saved['closing']['notes'] !== $notes || ! hash_equals($saved['closing']['fingerprint'], $expected)) {
                    throw new DomainException('Permintaan closing sudah dipakai untuk data lain. Muat ulang halaman.');
                }

                return $old;
            }
            $check = $this->check($actor, $input);
            $this->assertClosable($check, $expected);
            if ($check['unchanged']) {
                return ManagementReport::findOrFail($check['previous_id']);
            }

            return $this->persist($actor, $check, $requestKey, $notes, true);
        });
    }

    private function persist(User $actor, array $check, string $requestKey, string $notes, bool $closed): ManagementReport
    {
        $p = $check['parameters'];
        $captured = C::now('UTC')->format('Y-m-d H:i:s.u');
        $status = $closed ? 'INTERNAL_PERIOD_CLOSED' : ($check['ready'] ? 'CHECKED_READY' : 'CHECKED_INCOMPLETE');
        $payload = ['access_company_ids' => $p['company_ids'], 'parameters' => $p,
            'captured_at' => $captured, 'version' => 'CLOSING1', 'banks' => [], 'documents' => [], 'exceptions' => [], 'sla' => [],
            'companies' => [['company_id' => $p['company_ids'][0], 'company_code' => Company::findOrFail($p['company_ids'][0])->company_code,
                'status' => $status, 'exceptions' => count(array_filter($check['checks'], fn ($row) => ! $row['passed']))]],
            'closing' => ['fingerprint' => $check['fingerprint'], 'evidence' => $check['evidence'], 'checks' => $check['checks'],
                'record_type' => $closed ? 'closed' : 'check', 'ready' => $check['ready'], 'month_end' => $check['month_end'],
                'notes' => $notes, 'actor_id' => $actor->id, 'actor_name' => $actor->name, 'previous_id' => $check['previous_id']]];
        $report = ManagementReport::create(['id' => (string) Str::uuid(), 'creator_id' => $actor->id,
            'environment' => $p['environment'], 'currency_code' => $p['currency'], 'period_start' => $check['parameters']['period_start'],
            'cutoff' => $check['parameters']['cutoff'], 'member_company_ids' => $p['company_ids'], 'payload' => $payload,
            'content_hash' => app(SnapshotEvidence::class)->hash($payload), 'request_key' => $requestKey, 'captured_at' => $captured,
            'report_kind' => $closed ? self::KIND : self::CHECK_KIND, 'schema_version' => 'CLOSING1']);
        $audit = app(AuditTrailService::class);
        $audit->append('reports', 'reports.captured', 'management_report', $report->id, $actor->id,
            after: ['checksum' => $report->content_hash, 'entity_ids' => $p['company_ids']]);
        $audit->append('reports', $closed ? 'closing.closed' : 'closing.checked', 'management_report', $report->id, $actor->id, $p['company_ids'][0],
            after: ['checksum' => $report->content_hash, 'status' => $status, 'environment' => $p['environment']]);

        return $report;
    }

    public function captureCheck(User $actor, array $input, string $expected, string $key, string $notes = ''): ManagementReport
    {
        $notes = trim($notes);
        Validator::make(compact('key', 'expected', 'notes'), ['key' => 'required|uuid',
            'expected' => 'required|regex:/^[a-f0-9]{64}$/D', 'notes' => 'nullable|string|max:1000'])->validate();
        $p = app(ManagementReports::class)->parameters($actor, $input);
        if (count($p['company_ids']) !== 1) {
            throw new DomainException('Pilih satu BU untuk menyimpan pemeriksaan.');
        }
        app(AccessControl::class)->authorize($actor, 'reports.capture', $p['company_ids'][0]);

        return DB::transaction(function () use ($actor, $input, $p, $expected, $key, $notes) {
            app(ManagementReports::class)->scope($actor, $p['company_ids'], 'reports.capture', lock: true);
            $requestKey = hash('sha256', 'monthly-check:'.$key);
            if ($old = ManagementReport::where('creator_id', $actor->id)->where('request_key', $requestKey)->first()) {
                $saved = app(ManagementReports::class)->open($actor, $old->id);
                if ($old->report_kind !== self::CHECK_KIND || $saved['parameters']['company_ids'] !== $p['company_ids']
                    || $saved['parameters']['environment'] !== $p['environment'] || $saved['parameters']['currency'] !== $p['currency']
                    || substr($saved['parameters']['cutoff'], 0, 7) !== substr($p['cutoff'], 0, 7)
                    || ! hash_equals($saved['closing']['fingerprint'], $expected) || $saved['closing']['notes'] !== $notes) {
                    throw new DomainException('Permintaan pemeriksaan sudah dipakai untuk data lain.');
                }

                return $old;
            }
            $check = $this->check($actor, $input);
            if (! hash_equals($check['fingerprint'], $expected)) {
                throw new DomainException('Bukti berubah. Periksa Closing kembali sebelum menyimpan.');
            }

            return $this->persist($actor, $check, $requestKey, $notes, false);
        });
    }

    public function prepareAnalysis(User $actor, array $input, string $module, int $sourceId, string $key): string
    {
        if (! in_array($module, ['ar', 'ap'], true)) {
            throw new DomainException('Modul analisis closing tidak valid.');
        }
        Validator::make(['key' => $key], ['key' => 'required|uuid'])->validate();
        unset($input['source_id']);
        $p = app(ManagementReports::class)->parameters($actor, $input);
        if (count($p['company_ids']) !== 1) {
            throw new DomainException('Pilih satu BU untuk analisis saldo closing.');
        }
        $p['cutoff'] = min(C::parse($p['cutoff'])->endOfMonth()->toDateString(), C::now('Asia/Jakarta')->toDateString());
        app(AccessControl::class)->authorize($actor, $module.'.reconcile', $p['company_ids'][0]);

        return DB::transaction(function () use ($actor, $p, $module, $sourceId, $key) {
            app(AccessControl::class)->lockForMutation($actor, $module.'.reconcile', $p['company_ids'][0]);
            $source = SapDataSource::whereKey($sourceId)->where('company_id', $p['company_ids'][0])
                ->where('environment', $p['environment'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $objects = app($module === 'ar' ? ArReconciliation::class : ApSourceSettlement::class)->requiredObjects();
            $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
                ->where('environment', $source->environment)->where('company_db', $source->company_db)
                ->where('period_start', '<=', $p['cutoff'])->where('period_end', '>=', $p['cutoff'])
                ->withRequiredObjects($objects)->inPublicationOrder()->first();
            if (! $snapshot) {
                throw new DomainException('Snapshot lengkap pada cut-off belum tersedia. Tarik data dari Koneksi SAP & Sync terlebih dahulu.');
            }
            app(SnapshotEvidence::class)->publishedContext($snapshot->id, $objects, $p['cutoff']);
            $analysis = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
            $hash = $analysis->inputHash($snapshot->id, $p['cutoff'], $p['currency'], $source->version);
            $query = app(DocumentAnalysisResults::class)->query($module, $snapshot, $p['cutoff'], $p['currency']);
            $existing = $query->where('input_hash', $hash)->whereIn('status', ['completed', 'queued', 'running'])->first();
            if ($existing) {
                if ($existing->status === 'completed') {
                    $analysis->integrity($existing);
                }

                return $existing->status === 'completed' ? 'Hasil analisis saldo masih berlaku dan dipakai kembali.' : 'Analisis saldo sudah mengantre atau sedang berjalan.';
            }
            $run = $analysis->request($actor, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => $p['cutoff'],
                'currency' => $p['currency'], 'request_key' => $key]);
            if (! in_array($run->status, ['queued', 'running'], true)) {
                throw new DomainException('Permintaan analisis ini belum berhasil. Periksa riwayat analisis pada modul terkait.');
            }

            return 'Analisis saldo seluruh invoice '.strtoupper($module).' mengantre. Tekan Periksa Closing setelah worker selesai.';
        });
    }
}
