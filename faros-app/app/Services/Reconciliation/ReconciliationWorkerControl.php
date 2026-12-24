<?php

namespace App\Services\Reconciliation;

use App\Models\{BankAccount, SapDataSource, User};
use App\Services\{AccessControl, AuditTrailService, ManagedWorkerLauncher, ManagedWorkerSupervisor};
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Operational recovery only; the existing worker retains every job's financial authority. */
class ReconciliationWorkerControl
{
    private function account(User $actor, int $id, string $permission): BankAccount
    {
        $account = BankAccount::whereKey($id)->where('is_active', true)
            ->where('environment', config('faros.data_partition'))->firstOrFail();
        app(AccessControl::class)->authorize($actor, $permission, $account->company_id);
        SapDataSource::whereKey($account->sap_data_source_id)->where('is_active', true)
            ->where('company_id', $account->company_id)->where('environment', $account->environment)->firstOrFail();
        return $account;
    }

    public function status(User $actor, int $accountId): array
    {
        $account = $this->account($actor, $accountId, 'bank.match.view');
        $runtime = app(ReconciliationRuntime::class);
        $worker = $runtime->worker();
        $supervisor = app(ManagedWorkerSupervisor::class)->state('reconciliation');
        // Matching has its own on-demand worker; report it even while the batch worker is off.
        if (! $worker['running']) {
            $matching = app(MatchingRuntime::class);
            $matchingWorker = $matching->worker();
            $matchingSupervisor = app(ManagedWorkerSupervisor::class)->state('matching');
            if ($matchingWorker['running'] || ($matchingSupervisor['locked'] ?? false)) {
                $runtime = $matching;
                $worker = $matchingWorker;
                $supervisor = $matchingSupervisor;
            }
        }
        $path = $runtime->path();
        $state = 'stopped';
        if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600) {
            $state = 'unavailable';
        } elseif (is_file($path.'.stop') && ($worker['running'] || ($supervisor['locked'] ?? false) || $this->locked($path.'.lock'))) {
            $state = 'stopping';
        } elseif (($supervisor['locked'] ?? false) && !$supervisor['running']) {
            $state = 'unresponsive';
        } elseif (!$worker['running'] && $this->locked($path.'.lock')) {
            $state = 'unresponsive';
        } elseif ($worker['running']) {
            $state = $supervisor['running'] ? 'running' : 'unmanaged';
        } elseif ($supervisor['running'] && ($supervisor['state'] ?? null) === 'idle') {
            $state = 'idle';
        } elseif ($supervisor['running'] || (is_file($path.'.supervisor.launch') && time() - filemtime($path.'.supervisor.launch') < 10)) {
            $state = 'starting';
        }
        $canManage = app(AccessControl::class)->allows($actor, 'bank.match.create', $account->company_id);
        return [
            'state' => $state, 'running' => in_array($state, ['running', 'unmanaged', 'idle'], true),
            'worker_kind' => $runtime instanceof MatchingRuntime ? 'matching' : 'reconciliation',
            'can_manage' => $canManage, 'can_start' => $canManage && in_array($state, ['stopped', 'unmanaged'], true),
            'label' => match ($state) {
                'running' => 'Aktif', 'idle' => 'Siaga', 'unmanaged' => 'Aktif tanpa penjaga', 'starting' => 'Sedang diaktifkan',
                'stopping' => 'Sedang dihentikan', 'unresponsive' => 'Perlu pemeriksaan', 'unavailable' => 'Belum siap', default => 'Tidak aktif',
            },
            'message' => match ($state) {
                'running' => 'Proses rekonsiliasi aktif. Antrean diproses sesuai urutan dan pemeriksaan sistem.',
                'idle' => 'Worker matching siap. Pencarian dimulai hanya setelah Anda menjalankannya.',
                'unmanaged' => 'Proses masih aktif. Aktifkan penjaga agar proses dapat berjalan kembali setelah berhenti.',
                'starting' => 'Menunggu proses terhubung. Status aktif tampil setelah proses benar-benar berjalan.',
                'stopping' => 'Pekerjaan aktif sedang diselesaikan sebelum proses berhenti. Periksa kembali setelah selesai.',
                'unresponsive' => 'Proses masih terkunci tetapi statusnya tidak diperbarui. Pemulihan otomatis ditahan agar pekerjaan aktif tidak terganggu; minta administrator memeriksa.',
                'unavailable' => 'Konfigurasi antrean belum siap. Minta administrator memeriksa konfigurasi sistem.',
                default => 'Proses rekonsiliasi tidak aktif. Jalankan kembali untuk melanjutkan antrean yang sudah tersimpan.',
            },
            'checked_at' => now('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    private function locked(string $path): bool
    {
        $handle = @fopen($path, 'c+');
        if (!$handle) return true;
        $free = flock($handle, LOCK_EX | LOCK_NB);
        if ($free) flock($handle, LOCK_UN);
        fclose($handle);
        return !$free;
    }

    public function start(User $actor, int $accountId): array
    {
        $account = $this->account($actor, $accountId, 'bank.match.create');
        $runtime = app(ReconciliationRuntime::class);
        $mutex = @fopen($runtime->path().'.ui-start.lock', 'c+');
        if (!$mutex) throw new DomainException('RECONCILIATION_WORKER_START_FAILED');
        if (!flock($mutex, LOCK_EX | LOCK_NB)) {
            fclose($mutex);
            $state = $this->status($actor, $accountId);
            $state['can_start'] = false;
            $state['message'] = 'Permintaan aktivasi sedang diproses. Periksa status kembali.';
            $this->audit($actor, $account, 'skipped', $state['state']);
            return $state;
        }
        try {
            $state = $this->status($actor, $accountId);
            if (!$state['can_start']) {
                $this->audit($actor, $account, 'skipped', $state['state']);
                return $state;
            }
            DB::transaction(function () use ($actor, $account) {
                app(AccessControl::class)->lockForMutation($actor, 'bank.match.create', $account->company_id);
                $this->account($actor, $account->id, 'bank.match.create');
                $this->audit($actor, $account, 'requested', 'starting');
            }, 3);
            try {
                // Fixed supervisor/queues, with original exclusive locks and cooperative-stop handling.
                app(ManagedWorkerLauncher::class)->ensure($state['worker_kind']);
            } catch (Throwable) {
                $this->audit($actor, $account, 'failed', 'stopped');
                throw new DomainException('RECONCILIATION_WORKER_START_FAILED');
            }
            $state = $this->status($actor, $accountId);
            $this->audit($actor, $account, 'observed', $state['state']);
            return $state;
        } finally {
            flock($mutex, LOCK_UN);
            fclose($mutex);
        }
    }

    private function audit(User $actor, BankAccount $account, string $action, string $state): void
    {
        app(AuditTrailService::class)->append('bank', 'worker.reconciliation_start_'.$action, 'bank_account', $account->id, $actor->id, $account->company_id,
            after: ['status' => $state, 'environment' => $account->environment, 'entity_ids' => ['source' => $account->sap_data_source_id], 'label' => 'Operational worker recovery; original job permissions and financial rules apply']);
    }
}
