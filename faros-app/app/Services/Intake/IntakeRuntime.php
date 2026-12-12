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
        $path = $this->path();
        $handle = fopen($path.'.lock', 'c+');
        if (! $handle) {
            return ['running' => false];
        }
        $free = flock($handle, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);
        $data = is_file($path.'.json') ? json_decode(file_get_contents($path.'.json'), true) : [];
        $fresh = time() - ($data['heartbeat'] ?? 0) < 30 || ($data['busy_until'] ?? 0) > time();

        return ['running' => ! $free && $fresh, 'queues' => self::QUEUES];
    }

    public function scanner(): array
    {
        $key = 'intake-health:'.hash('sha256', (string) config('intake.scanner_binary').'|'.config('intake.scanner_database'));

        return Cache::remember($key, 15, fn () => app(ScannerHealth::class)->check());
    }

    public function presentation(StatementImport $i, bool $withParser = false): array
    {
        $worker = $this->worker();
        $scanner = $this->scanner();
        $unavailable = $i->scan_status === 'blocked' && preg_match('/^INTAKE_SCANNER_/', $i->error_code ?? '');
        $state = match ($i->scan_status) {
            'scanning' => 'SCANNING','clean' => 'CLEAN','infected' => 'INFECTED','blocked' => $unavailable ? 'SCANNER_UNAVAILABLE' : 'SCAN_FAILED',default => ! $scanner['ready'] ? 'SCANNER_UNAVAILABLE' : 'PENDING_SCAN'
        };
        $labels = ['PENDING_SCAN' => 'Menunggu scan', 'SCANNING' => 'Sedang diperiksa', 'CLEAN' => 'Bersih', 'INFECTED' => 'Berbahaya / ditolak', 'SCAN_FAILED' => 'Pemeriksaan gagal', 'SCANNER_UNAVAILABLE' => 'Scanner belum siap'];
        $reason = $i->error_code ?: (in_array($i->scan_status, ['pending', 'scanning'], true) && ! $scanner['ready'] ? $scanner['reason_code'] : null);
        $stale = $i->scan_status === 'scanning' && $i->scan_started_at?->lt(now('UTC')->subSeconds(config('intake.scan_lease_seconds')));
        $queue = match ($i->scan_status) {
            'pending' => $worker['running'] ? 'Mengantre' : 'Worker berhenti - antrean menunggu','scanning' => $stale ? 'Worker terputus / perlu retry' : 'Diproses worker',default => 'Selesai / dihentikan'
        };
        $data = ['security_state' => $state, 'security_label' => $labels[$state], 'queue_status' => $queue, 'uploaded_at' => $i->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s'), 'scan_started_at' => $i->scan_started_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s'), 'scan_finished_at' => $i->scan_finished_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s'), 'reason_code' => $reason, 'error_message' => OperationMessage::forCode($reason), 'retry_ready' => (bool) $scanner['ready'] && ($i->scan_status === 'blocked' || $stale), 'poll' => in_array($i->scan_status, ['pending', 'scanning'], true), 'worker_running' => $worker['running']];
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
