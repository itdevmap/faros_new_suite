<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ApSourceSettlement;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ReconciliationSnapshotSelectionTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar', ArReconciliation::class], ['ap', ApSourceSettlement::class]];
    }

    #[DataProvider('modules')]
    public function test_default_prefers_complete_document_publication_at_same_capture_time(string $module, string $engine): void
    {
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => true]);
        Date::setTestNow(Date::parse('2026-12-10 04:05:00', 'UTC'));
        try {
            $this->financeFixture();
            $objects = $module === 'ar' ? $this->unresolvedAr($this->arObjects()) : $this->unresolvedAp($this->apObjects());
            $old = $this->snapshot($objects);
            $document = $this->snapshot($objects);
            $bank = $this->snapshot($this->objects);
            self::assertSame($document->captured_at, $bank->captured_at);

            $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
            $this->get('/workspace/'.$module.'?cutoff=2026-11-02')->assertOk()
                ->assertViewHas('targets', fn (array $targets) => ($targets[$this->source->id]['snapshot']->id ?? null) === $document->id)
                ->assertViewHas('currency', 'IDR')->assertViewHas('cutoff', '2026-11-02');
            $this->get('/workspace/'.$module.'?cutoff=2026-11-02&snapshot_id='.$bank->id)->assertOk()
                ->assertViewHas('snapshots', fn ($snapshots) => $snapshots->sole()->id === $bank->id)
                ->assertViewHas('targets', [])->assertViewHas('runs', []);
            $this->get('/workspace/'.$module.'?cutoff=2026-10-01')->assertOk()->assertViewHas('targets', [])
                ->assertSee('Belum ada snapshot yang mencakup cut-off dan objek wajib.');

            $evidence = app(SnapshotEvidence::class);
            $required = app($engine)->requiredObjects();
            self::assertSame($document->id, $evidence->documentSnapshots(collect([$this->source]), $required, '2026-11-02', null)->first()->id);
            self::assertSame($document->id, $evidence->publishedContext($document->id, $required, '2026-11-02')['snapshot']->id);
            $this->expectExceptionObject(new DomainException('RECON_SNAPSHOT_STALE'));
            $evidence->readFinancial($old->id, $required, '2026-11-02');
        } finally {
            Date::setTestNow();
        }
    }

    public function test_explicit_document_snapshot_cannot_escape_source_or_company(): void
    {
        $this->financeFixture();
        $bank = $this->sap;
        $original = $this->source;
        $otherCompany = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'OTHER_SELECTOR', 'company_name' => 'Synthetic selector QA']);
        $foreignIds = [];
        foreach ([$this->company->id, $otherCompany->id] as $companyId) {
            $this->source = app(SapRegistry::class)->create($this->admin, [
                'company_id' => $companyId, 'environment' => 'Testing', 'company_db' => 'SELECTOR_QA_'.$companyId,
                'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
            ], ['username' => 'synthetic-reader', 'password' => 'synthetic-contract-only']);
            app(SecurityAdministration::class)->grantCompany($this->admin, $this->reviewer->id, $companyId, true, false);
            $foreignIds[] = $this->snapshot($this->arObjects())->id;
        }
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$original->id])->assertRedirect();
        foreach ($foreignIds as $foreignId) {
            $this->get('/workspace/ar?snapshot_id='.$foreignId)->assertNotFound();
        }
        $this->actingAs($this->maker)->get('/workspace/bank?tab=Bank-to-GL&snapshot_id='.$bank->id)->assertOk();
    }
}
