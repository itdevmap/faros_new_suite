<?php

namespace App\Jobs;

use App\Models\BankAccount;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\Reconciliation\BankDocumentIssues;
use DomainException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class WarmBankIssueEvidence implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 480;

    public int $uniqueFor = 900;

    public function __construct(
        public int $actorId,
        public int $accountId,
        public string $snapshotId,
        public string $from,
        public string $until,
        public ?string $invoiceModule,
    ) {}

    public function uniqueId(): string
    {
        return hash('sha256', json_encode([
            app()->environment(), config('database.connections.mysql.host'),
            config('database.connections.mysql.port'), config('database.connections.mysql.database'),
            $this->actorId, $this->accountId, $this->snapshotId, $this->from, $this->until, $this->invoiceModule,
        ], JSON_THROW_ON_ERROR));
    }

    public function uniqueVia(): Repository
    {
        return Cache::store('file');
    }

    public function preparationError(): ?string
    {
        return $this->uniqueVia()->get($this->errorKey());
    }

    public function isPreparing(): bool
    {
        return $this->uniqueVia()->has($this->preparingKey());
    }

    public function markQueued(): bool
    {
        return $this->uniqueVia()->add($this->preparingKey(), 'queued', 90);
    }

    public function clearPreparation(): void
    {
        $this->uniqueVia()->forget($this->preparingKey());
    }

    public function handle(BankDocumentIssues $issues): void
    {
        $cache = $this->uniqueVia();
        $cache->put($this->preparingKey(), 'running', $this->timeout);
        try {
            $issues->invoiceLinks(
                User::findOrFail($this->actorId),
                BankAccount::findOrFail($this->accountId),
                SapSnapshot::findOrFail($this->snapshotId),
                $this->from,
                $this->until,
                $this->invoiceModule,
            );
            $cache->forget($this->errorKey());
        } catch (Throwable $error) {
            $code = $error instanceof DomainException && preg_match('/^[A-Z_]+$/D', $error->getMessage())
                ? $error->getMessage()
                : 'BANK_ISSUE_PREPARATION_FAILED';

            throw new RuntimeException($code);
        } finally {
            $this->clearPreparation();
        }
    }

    public function failed(?Throwable $error): void
    {
        $code = $error instanceof RuntimeException && preg_match('/^[A-Z_]+$/D', $error->getMessage())
            ? $error->getMessage()
            : 'BANK_ISSUE_PREPARATION_FAILED';
        $cache = $this->uniqueVia();
        $cache->put($this->errorKey(), $code, 60);
        $cache->forget($this->preparingKey());
    }

    private function errorKey(): string
    {
        return 'faros:bank:issue-preparation-error:'.$this->uniqueId();
    }

    private function preparingKey(): string
    {
        return 'faros:bank:issue-preparing:'.$this->uniqueId();
    }
}
