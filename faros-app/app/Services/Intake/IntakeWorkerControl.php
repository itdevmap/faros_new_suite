<?php

namespace App\Services\Intake;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

class IntakeWorkerControl
{
    public function status(): array
    {
        $runtime = app(IntakeRuntime::class);
        $worker = $runtime->worker();
        $state = $worker['state'];
        if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600 || app()->configurationIsCached()) {
            $state = 'unavailable';
        } elseif ($state === 'stopped' && $this->starting($runtime)) {
            $state = 'starting';
        }

        $data=$this->present($state);
        $data['supervised']=$worker['supervised'];
        $data['can_start']=in_array($state,['stopped','running'],true) && !$worker['supervised'];
        if(!$runtime->scanner()['ready']){$data['can_start']=false;$data['message']='Scanner belum siap. Periksa antivirus sebelum mengaktifkan worker.';}
        elseif (! \App\Support\MalwareScanPolicy::enabled()) { $data['message'] = 'Antivirus dinonaktifkan melalui konfigurasi server. Worker memproses validasi file dan parsing tanpa scan antivirus.'; }
        if (\App\Support\RuntimePause::paused($runtime->path())) {
            $data['state'] = $worker['running'] ? 'stopping' : 'paused';
            $data['can_start'] = false;
            $data['label'] = $worker['running'] ? 'Menyelesaikan pekerjaan' : 'Dinonaktifkan';
            $data['message'] = 'Penghentian dikelola dari Worker & Scheduler. Antrean tetap tersimpan.';
        }
        return $data;
    }

    public function start(User $actor): array
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        return $this->startAccepted($actor);
    }

    public function startSystem(): array
    {
        if(PHP_SAPI!=='cli')throw new DomainException('INTAKE_CLI_ONLY');
        return $this->startAccepted(null);
    }

    private function startAccepted(?User $actor): array
    {
        if (\App\Support\RuntimePause::paused(app(IntakeRuntime::class)->path())) return $this->status();
        app(ScannerHealth::class)->assertReady();
        $runtime = app(IntakeRuntime::class);
        $mutex = @fopen($runtime->path().'.launch.lock', 'c+');
        if (! $mutex) {
            $this->audit($actor, 'worker.start_failed', 'unavailable', 'INTAKE_WORKER_STORAGE_UNAVAILABLE');
            throw new DomainException('INTAKE_WORKER_START_FAILED');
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
                if($actor)app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
                $this->audit($actor, 'worker.start_requested', 'starting');
            }, 3);
            $lease = $runtime->path().'.launch.json';
            try {
                if (@file_put_contents($lease, json_encode(['requested_at' => time()]), LOCK_EX) === false) {
                    throw new DomainException('INTAKE_WORKER_STORAGE_UNAVAILABLE');
                }
                if(is_file($runtime->path().'.stop'))unlink($runtime->path().'.stop');
                app(IntakeWorkerLauncher::class)->launch();
            } catch (Throwable) {
                @unlink($lease);
                $this->audit($actor, 'worker.start_failed', 'stopped', 'INTAKE_WORKER_LAUNCH_UNAVAILABLE');
                throw new DomainException('INTAKE_WORKER_START_FAILED');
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

    private function starting(IntakeRuntime $runtime): bool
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
                'running' => 'Aktif', 'starting' => 'Sedang diaktifkan', 'restarting'=>'Pemulihan otomatis', 'stopping'=>'Sedang dihentikan',
                'unresponsive' => 'Perlu pemeriksaan', 'unavailable' => 'Belum siap', default => 'Tidak aktif',
            },
            'message' => match ($state) {
                'running' => 'Worker siap memproses antrean scan dan parsing rekening koran.',
                'starting' => 'Permintaan aktivasi diterima. Menunggu worker terhubung.',
                'restarting'=>'Penjaga aktif; worker sedang dihidupkan kembali. Antrean tetap tersimpan.',
                'stopping'=>'Permintaan berhenti diterima. Tugas saat ini diselesaikan sebelum worker berhenti.',
                'unresponsive' => 'Proses masih terkunci tetapi statusnya tidak diperbarui. Hubungi administrator untuk pemeriksaan.',
                'unavailable' => 'Konfigurasi antrean atau penyimpanan worker belum siap. Hubungi administrator.',
                default => 'Antrean scan dan parsing menunggu sampai worker diaktifkan.',
            },
            'checked_at' => now('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    private function audit(?User $actor, string $action, string $state, ?string $reason = null): void
    {
        app(AuditTrailService::class)->append('intake', $action, 'intake_worker', actorId: $actor?->id,
            after: array_filter(['status' => $state, 'environment' => app()->environment(), 'reason_code' => $reason], fn ($value) => $value !== null));
    }
}
