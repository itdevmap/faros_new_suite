<?php

namespace App\Console\Commands;

use App\Models\ClosingAutomaticSource;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingAutomatic;
use App\Services\Sap\SapWorkerControl;
use Illuminate\Console\Command;
use Throwable;

class ClosingAutomaticSync extends Command
{
    protected $signature = 'faros:closing:sync {--actor=} {--source=*} {--sap-environment=Production} {--mode=incremental} {--start=} {--end=} {--enable} {--pause} {--resume} {--due} {--run-now}';

    protected $description = 'Configure/queue authorized automatic Closing reads; no SAP business writes.';

    public function handle(): int
    {
        if (($this->option('pause') && $this->option('resume')) || (($this->option('pause') || $this->option('resume')) && ($this->option('due') || $this->option('enable') || $this->option('start') || $this->option('end')))) {
            $this->error('Pause/resume must be separate from configuration or due collection.');

            return self::FAILURE;
        }
        if ($this->option('due')) {
            $count = app(ClosingAutomatic::class)->enqueueDue();
            if ($count > 0) {
                $started = false;
                foreach (ClosingAutomaticSource::where('enabled', true)->get() as $row) {
                    try {
                        $actor = User::findOrFail($row->actor_id);
                        foreach (array_keys(ClosingAccess::TABS) as $tab) {
                            app(ClosingAccess::class)->authorize($actor, $tab, [$row->company_id]);
                        }
                        app(SapWorkerControl::class)->start($actor);
                        $started = true;
                        break;
                    } catch (Throwable) {
                        continue;
                    }
                }
                if (! $started) {
                    $this->error('Authorized SAP worker unavailable; retained queue/status requires operator attention.');

                    return self::FAILURE;
                }
            }
            $this->line((string) $count);

            return self::SUCCESS;
        }
        $actor = User::find($this->option('actor'));
        if (! $actor || ! in_array($this->option('sap-environment'), ['Production', 'Testing'], true)) {
            $this->error('Valid actor and SAP environment required.');

            return self::FAILURE;
        }
        $sources = SapDataSource::where('is_active', true)->whereIn('company_id', Company::where('is_active', true)->select('id'))
            ->where('environment', $this->option('sap-environment'))->when($this->option('source'), fn ($q, $ids) => $q->whereIn('id', $ids))->get();
        $failed = false;
        foreach ($sources as $source) {
            try {
                if ($this->option('pause') || $this->option('resume')) {
                    app(ClosingAutomatic::class)->setEnabled($actor, $source, (bool) $this->option('resume'));
                } else {
                    app(ClosingAutomatic::class)->configure($actor, $source, $this->option('mode'), $this->option('start'), $this->option('end'), (bool) $this->option('enable'));
                }
                if ($this->option('run-now')) {
                    app(ClosingAutomatic::class)->tick($source->id);
                }
                $this->line(json_encode(['source_id' => $source->id, 'company_id' => $source->company_id, 'configured' => true]));
            } catch (Throwable) {
                $this->error('Source '.$source->id.': configuration refused; inspect authorized audit/status.');
                $failed = true;
            }
        }

        return $failed || $sources->isEmpty() ? self::FAILURE : self::SUCCESS;
    }
}
