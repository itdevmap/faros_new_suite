<?php

namespace App\Services\Intake;

use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Services\Parsing\ParsingProgress;
use App\Support\OperationMessage;
use Illuminate\Support\Facades\Cache;

class IntakeRuntime
{
    public const QUEUES = ['intake', 'parsing', 'email'];
    private int $lastPulse = 0;
    private int $busySeconds = 0;

    public function identity(): string
    {
        return hash('sha256', json_encode([implode(',', self::QUEUES), app()->environment(), config('database.default'),
            array_intersect_key(config('database.connections.mysql'), array_flip(['driver','url','host','port','database','username','unix_socket'])),
            config('queue.default'), config('queue.connections.database')], JSON_THROW_ON_ERROR));
    }

    public function prepareMemory(): bool
    {
        if (ini_parse_quantity((string) ini_get('memory_limit')) < 512 * 1024 * 1024) {
            if (ini_set('memory_limit', '512M') === false) return false;
        }
        return ini_parse_quantity((string) ini_get('memory_limit')) >= 512 * 1024 * 1024;
    }

    public function pulse(int $busy = 0): void
    {
        $this->lastPulse = time(); $this->busySeconds = $busy;
        file_put_contents($this->path().'.json', json_encode(['pid'=>getmypid(), 'heartbeat'=>$this->lastPulse, 'busy_until'=>$busy ? $this->lastPulse + $busy : 0]), LOCK_EX);
    }

    public function keepAlive(): void
    {
        if ($this->busySeconds > 0 && time() - $this->lastPulse >= 15) $this->pulse($this->busySeconds);
    }

    public function path(): string
    {
        $dir = storage_path('app/private/runtime');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        return $dir.'/intake-'.substr(hash('sha256', app()->environment().'|'.config('database.connections.mysql.database')), 0, 16);
    }

    public function worker(): array
    {
        $worker = $this->processState(''); $supervisor = $this->processState('.supervisor');
        $state = $worker['locked'] ? ($worker['fresh'] ? 'running' : 'unresponsive') : 'stopped';
        if (!$worker['locked'] && $supervisor['locked']) $state = $supervisor['fresh'] ? 'restarting' : 'unresponsive';
        if(($worker['locked']||$supervisor['locked'])&&is_file($this->path().'.stop'))$state='stopping';
        return ['running'=>$state==='running', 'locked'=>$worker['locked'], 'state'=>$state,
            'supervised'=>$supervisor['locked'] && $supervisor['fresh'], 'queues'=>self::QUEUES];
    }

    private function processState(string $suffix): array
    {
        $path=$this->path().$suffix; $handle=@fopen($path.'.lock','c+');
        if (!$handle) return ['locked'=>true,'fresh'=>false];
        $free=flock($handle,LOCK_EX|LOCK_NB);if($free)flock($handle,LOCK_UN);fclose($handle);
        $data=is_file($path.'.json') ? json_decode(@file_get_contents($path.'.json') ?: '{}',true) : [];
        return ['locked'=>!$free, 'fresh'=>time()-($data['heartbeat']??0)<30 || ($data['busy_until']??0)>time()];
    }

    public function scanner(): array
    {
        $key = 'intake-health:'.hash('sha256', (\App\Support\MalwareScanPolicy::enabled() ? 'enabled|' : 'disabled|').(string) config('intake.scanner_binary').'|'.config('intake.scanner_database'));

        return Cache::remember($key, 15, fn () => app(ScannerHealth::class)->check());
    }

    public function presentation(StatementImport $i, bool $withParser = false): array
    {
        $worker = $this->worker();
        $scanner = in_array($i->scan_status, ['clean', 'infected'], true)
            ? ['ready' => false, 'reason_code' => null]
            : $this->scanner();
        $unavailable = $i->scan_status === 'blocked' && preg_match('/^INTAKE_SCANNER_/', $i->error_code ?? '');
        $state = match ($i->scan_status) {
            'skipped' => 'SCAN_DISABLED', 'scanning' => 'SCANNING','clean' => 'CLEAN','infected' => 'INFECTED','blocked' => $unavailable ? 'SCANNER_UNAVAILABLE' : 'SCAN_FAILED',default => ! $scanner['ready'] ? 'SCANNER_UNAVAILABLE' : 'PENDING_SCAN'
        };
        $labels = ['SCAN_DISABLED' => 'Antivirus dinonaktifkan', 'PENDING_SCAN' => 'Menunggu scan', 'SCANNING' => 'Sedang diperiksa', 'CLEAN' => 'Bersih', 'INFECTED' => 'Berbahaya / ditolak', 'SCAN_FAILED' => 'Pemeriksaan gagal', 'SCANNER_UNAVAILABLE' => 'Scanner belum siap'];
        $reason = $i->error_code ?: (in_array($i->scan_status, ['pending', 'scanning'], true) && ! $scanner['ready'] ? $scanner['reason_code'] : null);
        $stale = $i->scan_status === 'scanning' && $i->scan_started_at?->lt(now('UTC')->subSeconds(config('intake.scan_lease_seconds')));
        $queue = match ($i->scan_status) {
            'pending' => $worker['running'] ? 'Mengantre' : 'Worker berhenti - antrean menunggu','scanning' => $stale ? 'Worker terputus / perlu retry' : 'Diproses worker',default => 'Selesai / dihentikan'
        };
        $data = ['security_state' => $state, 'security_label' => $labels[$state], 'queue_status' => $queue, 'uploaded_at' => $i->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s'), 'scan_started_at' => $i->scan_started_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s'), 'scan_finished_at' => $i->scan_finished_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s'), 'reason_code' => $reason, 'error_message' => OperationMessage::forCode($reason), 'retry_ready' => (bool) $scanner['ready'] && ($i->scan_status === 'blocked' || $stale || ($i->scan_status === 'skipped' && \App\Support\MalwareScanPolicy::enabled())), 'poll' => in_array($i->scan_status, ['pending', 'scanning'], true), 'worker_running' => $worker['running']];
        if ($withParser) {
            $run = StatementParseRun::where('statement_import_id', $i->id)->latest()->first();
            $data['parser_status'] = $run?->status;
            $data['parser_message'] = OperationMessage::forCode($run?->error_code);
            if ($run) {
                $data = array_merge($data, app(ParsingProgress::class)->forRun($run));
            }
        }

        return $data;
    }
}
