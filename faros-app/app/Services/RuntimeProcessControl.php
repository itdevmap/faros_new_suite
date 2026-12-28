<?php

namespace App\Services;

use App\Models\User;
use App\Services\Intake\IntakeWorkerLauncher;
use App\Services\Intake\ScannerHealth;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Throwable;

class RuntimeProcessControl
{
    private const LABELS = ['intake' => 'Dokumen', 'sap' => 'SAP', 'reconciliation' => 'Rekonsiliasi', 'closing' => 'Closing', 'scheduler' => 'Scheduler FAROS'];

    public function status(): array
    {
        $rows = [];
        foreach (ProcessRuntime::GROUPS as $group => $kinds) {
            try {
                $parts = array_map(fn ($kind) => app(ProcessRuntime::class)->state($kind), $kinds);
                $states = array_column($parts, 'state');
                $healthy = array_intersect($states, ['running', 'idle', 'external']);
                $state = match (true) {
                    in_array('stopping', $states, true) => 'stopping',
                    in_array('unresponsive', $states, true) => 'unresponsive',
                    count(array_filter($states, fn ($s) => $s === 'paused')) === count($states) => 'paused',
                    count($healthy) === count($states) => in_array('external', $states, true) ? 'external' : (count(array_filter($states, fn ($s) => $s === 'idle')) === count($states) ? 'idle' : 'running'),
                    (bool) $healthy => 'partial',
                    in_array('starting', $states, true) => 'starting',
                    in_array('waiting_memory', $states, true) => 'waiting_memory',
                    default => 'stopped',
                };
                if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600
                    || ($group === 'intake' && app()->configurationIsCached())) {
                    $state = 'unavailable';
                }
            } catch (Throwable) {
                $state = 'unavailable';
                $states = [];
            }
            $rows[$group] = [
                'name' => self::LABELS[$group], 'state' => $state,
                'running' => in_array($state, ['running', 'idle', 'external'], true),
                'can_start' => in_array($state, ['paused', 'stopped', 'partial'], true),
                'can_stop' => $state !== 'paused' && $state !== 'stopping' && $state !== 'unavailable',
                'label' => match ($state) {
                    'running' => 'Aktif', 'idle' => 'Siaga', 'external' => 'Cron terdeteksi', 'partial' => 'Sebagian aktif',
                    'starting' => 'Sedang diaktifkan', 'stopping' => 'Menyelesaikan pekerjaan', 'paused' => 'Dinonaktifkan',
                    'waiting_memory' => 'Menunggu kapasitas',
                    'unresponsive' => 'Perlu pemeriksaan', 'unavailable' => 'Belum siap', default => 'Tidak aktif',
                },
            ];
        }

        return ['processes' => $rows, 'checked_at' => now('Asia/Jakarta')->format('d M Y H:i:s').' WIB'];
    }

    public function change(User $actor, string $group, string $action): array
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        if (! isset(ProcessRuntime::GROUPS[$group]) || ! in_array($action, ['start', 'stop'], true)) {
            throw new DomainException('PROCESS_ACTION_INVALID');
        }
        $runtime = app(ProcessRuntime::class);
        $path = $runtime->path(ProcessRuntime::GROUPS[$group][0]);
        $mutex = @fopen($path.'.control.lock', 'c+');
        if (! $mutex || ! flock($mutex, LOCK_EX | LOCK_NB)) {
            if ($mutex) {
                fclose($mutex);
            }
            throw new DomainException('PROCESS_CONTROL_BUSY');
        }
        try {
            $state = $this->status()['processes'][$group];
            if ($action === 'start' && ! $state['can_start']) {
                return $this->status();
            }
            if ($action === 'start' && $group === 'intake') {
                app(ScannerHealth::class)->assertReady();
            }
            DB::transaction(function () use ($actor, $group, $action): void {
                app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
                app(AuditTrailService::class)->append('system', 'process.'.$action.'_requested', 'runtime_process', $group, $actor->id,
                    after: ['environment' => app()->environment(), 'reason_code' => $action === 'stop' ? 'PROCESS_COOPERATIVE_STOP' : 'PROCESS_START_REQUESTED']);
            }, 3);
            foreach (ProcessRuntime::GROUPS[$group] as $kind) {
                $componentPath = $runtime->path($kind);
                if ($action === 'stop') {
                    $runtime->write($componentPath.'.paused', 'paused');
                    $runtime->write($componentPath.'.stop', 'stop');
                } else {
                    // A paused component still draining must never have its stop revoked.
                    if ($runtime->state($kind)['state'] === 'stopping') {
                        throw new DomainException('PROCESS_STILL_STOPPING');
                    }
                    $runtime->remove($componentPath.'.paused');
                    $runtime->remove($componentPath.'.stop');
                    if ($kind === 'intake') {
                        $runtime->write($componentPath.'.launch.json', json_encode(['requested_at' => time()], JSON_THROW_ON_ERROR));
                        app(IntakeWorkerLauncher::class)->launch();
                    } elseif ($kind === 'scheduler') {
                        if ($runtime->state($kind)['state'] !== 'external') {
                            app(SchedulerLauncher::class)->launch();
                        }
                    } else {
                        app(ManagedWorkerLauncher::class)->ensure($kind);
                    }
                }
            }

            return $this->status();
        } catch (AuthorizationException $error) {
            throw $error;
        } catch (Throwable $error) {
            try {
                app(AuditTrailService::class)->append('system', 'process.control_failed', 'runtime_process', $group, $actor->id,
                    after: ['reason_code' => 'PROCESS_CONTROL_FAILED', 'environment' => app()->environment()]);
            } catch (Throwable) {
                report(new \RuntimeException('PROCESS_CONTROL_FAILED'));
            }
            if ($action === 'start' && $group === 'intake') {
                $runtime->remove($path.'.launch.json');
            }
            throw new DomainException('PROCESS_CONTROL_FAILED', previous: $error);
        } finally {
            flock($mutex, LOCK_UN);
            fclose($mutex);
        }
    }
}
