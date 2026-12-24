<?php

namespace App\Services\Sap;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

class SapWorkerControl
{
    public function status(): array
    {
        $runtime = app(SapRuntime::class);
        $worker = $runtime->worker();
        $state = $worker['state'];
        if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600) {
            $state = 'unavailable';
        } elseif ($state === 'stopped' && $this->starting($runtime)) {
            $state = 'starting';
        }

        $result=$this->present($state);
        if (\App\Support\RuntimePause::paused($runtime->path())) {
            $result['state'] = $worker['running'] ? 'stopping' : 'paused';
            $result['can_start'] = false;
            $result['label'] = $worker['running'] ? 'Menyelesaikan pekerjaan' : 'Dinonaktifkan';
            $result['message'] = 'Penghentian dikelola dari Worker & Scheduler. Antrean tetap tersimpan.';
        }
        $actor=\Illuminate\Support\Facades\Auth::user();
        if($actor&&app(AccessControl::class)->allows($actor,'sap.connection.manage')){
            $result['monitoring']=app(\App\Services\OperationalTelemetry::class)->infrastructure();
            $result['monitoring']['supervisor']=app(\App\Services\ManagedWorkerSupervisor::class)->state('sap');
            $result['monitoring']['reconciliation']=app(\App\Services\Reconciliation\ReconciliationRuntime::class)->worker();
        }
        return $result;
    }

    public function start(User $actor): array
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        $runtime = app(SapRuntime::class);
        $mutex = @fopen($runtime->path().'.launch.lock', 'c+');
        if (! $mutex) {
            $this->audit($actor, 'worker.start_failed', 'unavailable', 'SAP_WORKER_STORAGE_UNAVAILABLE');
            throw new DomainException('SAP_WORKER_START_FAILED');
        }
        if (! flock($mutex, LOCK_EX | LOCK_NB)) {
            fclose($mutex);
            $this->audit($actor, 'worker.start_skipped', 'starting');

            return $this->present('starting');
        }
        try {
            $state = $this->status();
            if (! $state['can_start']) {
                $this->audit($actor, 'worker.start_skipped', $state['state']);

                return $state;
            }
            DB::transaction(function () use ($actor) {
                app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
                $this->audit($actor, 'worker.start_requested', 'starting');
            }, 3);
            $lease = $runtime->path().'.launch.json';
            try {
                if (@file_put_contents($lease, json_encode(['requested_at' => time()]), LOCK_EX) === false) {
                    throw new DomainException('SAP_WORKER_STORAGE_UNAVAILABLE');
                }
                app(SapWorkerLauncher::class)->launch();
            } catch (Throwable) {
                @unlink($lease);
                $this->audit($actor, 'worker.start_failed', 'stopped', 'SAP_WORKER_LAUNCH_UNAVAILABLE');
                throw new DomainException('SAP_WORKER_START_FAILED');
            }
            // Report active only when the managed process has acquired its own lock/heartbeat.
            $deadline = microtime(true) + 2;
            do {
                $state = $this->status();
                if ($state['state'] !== 'starting') {
                    break;
                }
                usleep(100000);
            } while (microtime(true) < $deadline);
            $this->audit($actor, 'worker.start_observed', $state['state']);

            return $state;
        } finally {
            flock($mutex, LOCK_UN);
            fclose($mutex);
        }
    }

    private function starting(SapRuntime $runtime): bool
    {
        $file = $runtime->path().'.launch.json';
        $lease = is_file($file) ? json_decode(@file_get_contents($file) ?: '{}', true) : [];

        return time() - ($lease['requested_at'] ?? 0) < 20;
    }

    private function present(string $state): array
    {
        return [
            'state' => $state,
            'running' => $state === 'running',
            'can_start' => $state === 'stopped',
            'label' => match ($state) {
                'running' => 'Aktif', 'starting' => 'Sedang diaktifkan',
                'unresponsive' => 'Perlu pemeriksaan', 'unavailable' => 'Belum siap', default => 'Tidak aktif',
            },
            'message' => match ($state) {
                'running' => 'Worker siap memproses antrean sinkronisasi SAP.',
                'starting' => 'Permintaan aktivasi diterima. Menunggu worker terhubung.',
                'unresponsive' => 'Proses masih terkunci tetapi statusnya tidak diperbarui. Hubungi administrator untuk pemeriksaan.',
                'unavailable' => 'Konfigurasi antrean atau penyimpanan worker belum siap. Hubungi administrator.',
                default => 'Antrean sinkronisasi menunggu sampai worker diaktifkan.',
            },
            'checked_at' => now('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    private function audit(User $actor, string $action, string $state, ?string $reason = null): void
    {
        app(AuditTrailService::class)->append('sap', $action, 'sap_worker', actorId: $actor->id,
            after: array_filter(['status' => $state, 'environment' => app()->environment(), 'reason_code' => $reason], fn ($value) => $value !== null));
    }
}
