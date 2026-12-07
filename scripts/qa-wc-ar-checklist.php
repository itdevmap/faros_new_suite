<?php
if (PHP_SAPI !== 'cli' || ! app()->environment('testing')) { throw new RuntimeException('OWNED_TESTING_ONLY'); }
App\Services\TestDatabaseGuard::assertSafe(app()->environment(), config('database.connections.mysql'), app()->configurationIsCached());
return new class {
    use Tests\Support\ReconciliationFixture, Tests\Support\ArFixture;
    protected function mock(string $class) { $m = Mockery::mock($class); app()->instance($class, $m); return $m; }
    protected function assertSame($a, $b, $detail = ''): void { if ($a !== $b) { throw new RuntimeException('QA_FIXTURE_CONTRACT'); } }
    public function seed(string $password): array {
        return Illuminate\Support\Facades\DB::transaction(function () use ($password) {
            $this->financeFixture(true);
            $o = $this->arObjects();
            $o['Invoices'][0]['PaidToDate'] = '150000';
            $o['Invoices'][0]['DocumentStatus'] = 'bost_Open';
            $o['Invoices'][0]['NumberOfInstallments'] = 1;
            $o['Invoices'][0]['DocNum'] = 'QA10010';
            $o['Invoices'][0]['CardName'] = 'SYNTHETIC CUSTOMER';
            unset($o['Invoices'][0]['UpdateDate']);
            for ($i = 11; $i <= 40; $i++) {
                $invoice = $o['Invoices'][0]; $invoice['DocEntry'] = $i; $invoice['DocNum'] = 'QA100'.$i;
                $invoice['TransNum'] = $i; $invoice['DocTotal'] = (string) ($i * 1000); $invoice['PaidToDate'] = '0';
                $o['Invoices'][] = $invoice;
            }
            $this->sap = $this->snapshot($o);
            $run = app(App\Services\Reconciliation\ArAnalysis::class)->request($this->maker, ['sap_snapshot_id' => $this->sap->id,
                'cutoff' => $this->sap->period_end, 'currency' => 'IDR', 'request_key' => (string) Illuminate\Support\Str::uuid()], false);
            app(App\Services\Reconciliation\ArAnalysis::class)->execute($run->id);
            $this->maker->update(['name' => 'Synthetic AR planning tester', 'password' => $password]);
            return ['company_id' => $this->company->id, 'source_id' => $this->source->id, 'account_id' => $this->account->id,
                'actors' => [$this->admin->id, $this->maker->id, $this->reviewer->id, $this->approver->id],
                'user' => ['id' => $this->maker->id, 'email' => $this->maker->email], 'run_id' => $run->id];
        });
    }
};
