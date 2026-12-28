<?php

namespace App\Services\Reconciliation;

use App\Services\ManagedWorkerLauncher;

/** Closing reads do not wait behind invoice analysis or bank matching jobs. */
class ClosingRuntime extends DisplayRuntime
{
    public function path(): string
    {
        return parent::path().'-closing';
    }

    public function worker(): array
    {
        return array_replace(parent::worker(), ['queues' => [config('closing.queue', 'closing_display')]]);
    }

    public function ensure(): void
    {
        if (! app()->runningUnitTests() && config('queue.default') === 'database') {
            app(ManagedWorkerLauncher::class)->ensure('closing');
        }
    }
}
