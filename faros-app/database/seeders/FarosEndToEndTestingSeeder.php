<?php

namespace Database\Seeders;

use App\Services\Uat\UatBatchSeeder;
use Illuminate\Database\Seeder;

final class FarosEndToEndTestingSeeder extends Seeder
{
    public function run(UatBatchSeeder $batches): void
    {
        $batch = $batches->create();
        $this->command?->info("{$batch->code} is ready in the existing FAROS E2E database.");
        $this->command?->line('Private login details: '.$batches->loginPath($batch));
    }
}
