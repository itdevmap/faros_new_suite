<?php

namespace App\Jobs;

use App\Services\Intake\CreditCardDocuments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ParseCreditCardDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public string $statement, public string $run) {}

    public function handle(CreditCardDocuments $documents): void
    {
        try {
            $documents->execute($this->statement, $this->run);
        } catch (\Throwable) {
            $documents->failed($this->statement, $this->run);
        }
    }

    public function failed(?\Throwable $error): void
    {
        app(CreditCardDocuments::class)->failed($this->statement, $this->run);
    }
}
