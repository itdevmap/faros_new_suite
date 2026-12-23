<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\CreditCardAccount;
use App\Models\CreditCardStatement;
use App\Models\Role;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\CreditCardDocuments;
use App\Services\Intake\MalwareScanner;
use App\Services\SecurityCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MasterDataCreditCardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(SecurityCatalog::class)->install();
    }

    private function actor(string $role, ?Company $company = null, bool $approve = false): User
    {
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::where('code', $role)->sole());
        if ($company) {
            DB::table('user_company_access')->insert([
                'user_id' => $actor->id, 'company_id' => $company->id, 'can_view' => true, 'can_approve' => $approve,
            ]);
        }

        return $actor;
    }

    private function company(string $code = 'CARDQA'): Company
    {
        return Company::create(['company_code' => $code, 'company_name' => 'Synthetic FAROS Company', 'is_active' => true]);
    }

    public function test_master_bank_and_card_filters_keep_status_pagination_and_company_scope(): void
    {
        $company = $this->company();
        $other = $this->company('CARDFILTERPEER');
        $reader = $this->actor('finance_staff', $company);
        $active = Bank::create(['code' => 'FILTERACTIVE', 'name' => 'Synthetic filter bank', 'is_active' => true]);
        $inactive = Bank::create(['code' => 'FILTEROFF', 'name' => 'Synthetic retired bank', 'is_active' => false]);
        $this->actingAs($reader);
        $this->get('/workspace/master-data?tab=Bank&q=FILTERACT&status=active')->assertOk()
            ->assertViewHas('records', fn ($rows) => $rows->pluck('id')->all() === [$active->id]);
        $this->get('/workspace/master-data?tab=Bank&q=Synthetic%20retired&status=inactive')->assertOk()
            ->assertViewHas('records', fn ($rows) => $rows->pluck('id')->all() === [$inactive->id]);

        $fields = ['company_id' => $company->id, 'bank_id' => $active->id, 'environment' => 'Testing', 'currency_code' => 'IDR'];
        foreach (range(1, 26) as $number) {
            CreditCardAccount::create($fields + ['last_four' => sprintf('%04d', $number), 'name' => sprintf('Pilot card %02d', $number), 'is_active' => true]);
        }
        $retired = CreditCardAccount::create($fields + ['last_four' => '0073', 'name' => 'Pilot retired', 'is_active' => false]);
        CreditCardAccount::create(array_replace($fields, ['company_id' => $other->id]) + ['last_four' => '0073', 'name' => 'Pilot peer', 'is_active' => false]);

        $url = '/workspace/master-data?tab=Kartu%20Kredit&mode=operational';
        $this->get($url.'&q=Pilot&status=active&bank_id='.$active->id.'&page=2')->assertOk()
            ->assertViewHas('records', fn ($rows) => $rows->total() === 26 && $rows->count() === 1 && $rows->first()->last_four === '0026');
        $this->get($url.'&q=0073&status=inactive')->assertOk()
            ->assertViewHas('records', fn ($rows) => $rows->pluck('id')->all() === [$retired->id])->assertDontSee('Pilot peer');
        $this->get($url.'&q=Pilot&bank_id='.$inactive->id)->assertOk()->assertViewHas('records', fn ($rows) => $rows->isEmpty());
    }

    public function test_statement_top_tabs_stay_and_inbox_tools_use_in_page_actions(): void
    {
        $company = $this->company();
        $maker = $this->actor('finance_staff', $company);
        $bank = Bank::create(['code' => 'NAV_BANK', 'name' => 'Synthetic Bank', 'is_active' => true]);
        CreditCardAccount::create([
            'bank_id' => $bank->id, 'company_id' => $company->id, 'environment' => 'Testing',
            'name' => 'Navigation Test Card', 'last_four' => '0073', 'currency_code' => 'IDR',
        ]);
        $url = '/workspace/statements';
        $expectedTabs = ['Inbox Masuk', 'Review & Approval', 'Riwayat'];

        foreach (['preview', 'operational'] as $mode) {
            $home = $this->actingAs($maker)->get($url.'?mode='.$mode)->assertOk();
            $nav = explode('</nav>', explode('class="control-tabs ops-tabs statements-workspace-tabs"', $home->getContent(), 2)[1], 2)[0];
            preg_match_all('/<span>(.*?)<\/span>/', $nav, $labels);
            $this->assertSame($expectedTabs, array_map('html_entity_decode', $labels[1]));
            $home->assertViewHas('tab', 'Email Inbox')->assertDontSee('aria-label="Alat Inbox Masuk"', false)
                ->assertSee('data-control-dialog="inbox-upload"', false)->assertSee('name="jenis_dokumen" data-inbox-kind', false);
            $this->get($url.'?mode='.$mode.'&tab=Email+Inbox&jenis_dokumen=kartu-kredit')->assertOk()
                ->assertViewHas('tab', 'Email Inbox')->assertSee('Dokumen Kartu Kredit')->assertViewHas('inboxKind', 'kartu-kredit')
                ->assertSee('Navigation Test Card')->assertSee('name="card_filters[status]"', false)
                ->assertDontSee('id="inbox-card-documents"', false)
                ->assertDontSee('aria-label="Alat Inbox Masuk"', false);

            $credit = $this->get($url.'?mode='.$mode.'&tab=Kartu+Kredit')->assertOk()
                ->assertViewIs('workspace.pages.credit-card-documents')->assertViewHas('tab', 'Kartu Kredit')
                ->assertSee('Dokumen Kartu Kredit');
            $credit->assertSee('Belum ada dokumen kartu kredit.')->assertSee('Navigation Test Card')
                ->assertSee('document_type=credit_card_statement')->assertDontSee(route('card-document.upload'));
            $manual = $this->get($url.'?mode='.$mode.'&tab=Upload+Manual&document_type=credit_card_statement')
                ->assertOk()->assertSeeInOrder(['Upload Dokumen', 'Jenis dokumen'])->assertDontSee('class="ops-grid"', false);
            $dom = new \DOMDocument;
            @$dom->loadHTML($manual->getContent());
            $xpath = new \DOMXPath($dom);
            $this->assertSame(1, $xpath->query('//form[@data-statement-upload]')->length);
            $this->assertSame(1, $xpath->query('//form[@data-statement-upload]//div[@data-upload-kind="bank_statement" and @hidden]//select[@disabled]')->length);
            $this->assertSame(1, $xpath->query('//form[@data-statement-upload]//div[@data-upload-kind="credit_card_statement" and not(@hidden)]')->length);
            $manual->assertSee(route('intake.document.upload'))->assertSee('Navigation Test Card')
                ->assertSee('Kelola Master Kartu Kredit');
        }

        foreach ([
            'PDF OCR Review' => 'Dokumen Sumber & OCR',
            'Spreadsheet Mapping' => 'Mapping & Parsing',
            'Review & Approval' => 'Antrean Review & Approval',
            'Riwayat' => 'Riwayat Dokumen Bank',
        ] as $tab => $heading) {
            $this->get($url.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee($heading)
                ->assertDontSee('aria-label="Alat Inbox Masuk"', false);
        }

        $this->get($url.'?tab=Dokumen+Kartu+Kredit')->assertOk()->assertViewHas('tab', 'Kartu Kredit');
        $this->post('/context/source', [
            'source_choice' => 'faros', 'return_page' => 'workspace',
            'return_module' => 'statements', 'return_tab' => 'Kartu Kredit',
        ])->assertRedirect(route('workspace.show', ['module' => 'statements', 'tab' => 'Kartu Kredit']));

        $this->flushSession()->actingAs($this->actor('system_admin'));
        $this->get($url.'?tab=Upload+Manual')->assertOk()->assertDontSee('<span>Kartu Kredit</span>', false);
        $this->get($url.'?tab=Kartu+Kredit')->assertForbidden()->assertDontSee('Navigation Test Card');
        $this->get($url.'?card_list=1')->assertForbidden()->assertDontSee('Navigation Test Card');
        $this->get($url.'?tab=Upload+Manual&document_type=credit_card_statement')->assertForbidden();
        $this->get($url.'?mode=operational')->assertOk()->assertDontSee('<span>Kartu Kredit</span>', false);
        $this->get($url.'?mode=operational&tab=Kartu+Kredit')->assertForbidden();
        $this->get($url.'?mode=operational&tab=Dokumen+Kartu+Kredit')->assertForbidden();
        $this->get($url.'?mode=operational&tab=Upload+Manual&document_type=credit_card_statement')->assertForbidden();
        $this->get($url.'?tab[]=Kartu+Kredit')->assertNotFound();

        $this->post('/context/source', [
            'source_choice' => 'preview', 'return_page' => 'workspace',
            'return_module' => 'statements', 'return_tab' => 'Kartu Kredit',
        ])->assertRedirect('/context')->assertSessionHas('control_error');
        $this->post(route('intake.document.upload'), ['mode' => 'preview'])->assertConflict();
    }

    public function test_sidebar_registry_and_scoped_master_routes(): void
    {
        $company = $this->company();
        $admin = $this->actor('system_admin', $company);
        $this->actingAs($admin)->get('/workspace/master-data')->assertOk()
            ->assertSeeInOrder(['title="Dashboard"', 'title="Dokumen Bank"',
                'title="Otorisasi &amp; Audit"', 'title="Master Data"'], false)
            ->assertDontSee('title="Gambar Referensi"', false)
            ->assertSee('id="v3-reference-info"', false)
            ->assertDontSee('data-nav-item="bank"', false)
            ->assertDontSee('data-nav-item="email-inbox"', false)
            ->assertDontSee('data-nav-item="credit-cards"', false)
            ->assertSeeInOrder(['aria-label="Master Data"', '<span>Bank</span>', '<span>Rekening Bank</span>', '<span>Kartu Kredit</span>'], false)
            ->assertSee('data-nav-item="master-data"', false);
        $html = $this->get('/dashboard')->assertOk()->getContent();
        $navigation = explode('</nav>', explode('id="v3-primary-nav"', $html, 2)[1], 2)[0];
        $this->assertSame(1, substr_count($navigation, 'title="Master Data"'));
        $this->get('/workspace/master-data?tab=Invalid')->assertNotFound();

        $this->post(route('master.bank'), ['code' => 'SAMPLE', 'name' => 'Sample Bank', 'is_active' => '1'])->assertRedirect();
        $this->postJson(route('master.bank'), ['code' => 'SAMPLE', 'name' => 'Duplicate Bank', 'is_active' => '1'])->assertUnprocessable();
        $bank = Bank::where('code', 'SAMPLE')->sole();
        $account = BankAccount::create([
            'company_id' => $company->id, 'environment' => 'Testing', 'bank_code' => 'OLD_CODE',
            'account_number' => '01234', 'last_four' => '1234', 'currency_code' => 'IDR', 'account_hash' => str_repeat('a', 64),
        ]);
        $this->post(route('master.rekening.link', $account->id), ['bank_id' => $bank->id])->assertRedirect();
        $this->assertSame($bank->id, $account->refresh()->bank_id);
        $this->assertSame('OLD_CODE', $account->bank_code);
        $this->assertSame(str_repeat('a', 64), $account->account_hash);
        $this->get('/workspace/master-data?tab=Rekening+Bank')->assertOk()->assertSee('Sample Bank');

        $this->post(route('master.card'), [
            'bank_id' => $bank->id, 'company_id' => $company->id, 'card_name' => 'Corporate Card', 'last_four' => '0073',
            'currency_code' => 'IDR', 'is_active' => '1',
        ])->assertRedirect();
        $this->get('/workspace/master-data?tab=Kartu+Kredit')->assertOk()->assertSee('Corporate Card')->assertSee('0073');
        $this->post(route('master.bank', $bank->id), ['code' => 'SAMPLE', 'name' => 'Sample Bank', 'is_active' => '0'])->assertRedirect();
        $this->assertFalse($bank->refresh()->is_active);

        $other = $this->actor('finance_staff', $this->company('OTHERQA'));
        $this->actingAs($other)->get('/workspace/master-data?tab=Kartu+Kredit')->assertOk()->assertDontSee('Corporate Card');
        $this->actingAs(User::factory()->create())->get('/workspace/master-data')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('title="Master Data"', false);
    }

    public function test_document_lifecycle_keeps_bank_ledger_separate_and_evidence_immutable(): void
    {
        $company = $this->company();
        $maker = $this->actor('finance_staff', $company);
        $reviewer = $this->actor('accounting_supervisor', $company);
        $approver = $this->actor('finance_accounting_manager', $company, true);
        $bank = Bank::create(['code' => 'SAMPLE', 'name' => 'Sample Bank', 'is_active' => true]);
        $card = CreditCardAccount::create(['bank_id' => $bank->id, 'company_id' => $company->id, 'environment' => 'Testing',
            'name' => 'Synthetic Card', 'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true]);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        Queue::fake();
        $before = DB::table('bank_transactions')->count();
        $csv = $this->fixture();
        $input = ['card_id' => $card->id, 'document_type' => 'credit_card_statement'];
        $url = route('card-document.upload');
        $manual = route('intake.document.upload');
        $this->actingAs($maker)->postJson($manual, $input + ['bank_account_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('bank_account_id');
        $this->post($manual, $input + ['file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonStructure(['id', 'url', 'message']);
        $statement = CreditCardStatement::where('credit_card_account_id', $card->id)->sole();
        $this->assertSame('queued', $statement->status);
        $this->actingAs($maker)->post($url, $input + ['file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)])->assertRedirect();
        $this->assertSame(1, CreditCardStatement::where('credit_card_account_id', $card->id)->count());
        $this->assertSame(1, DB::table('credit_card_parse_runs')->where('credit_card_statement_id', $statement->id)->count());
        $otherCard = $card->replicate()->fill(['name' => 'Synthetic card with the same last four']);
        $otherCard->save();
        $this->post($url, ['card_id' => $otherCard->id, 'document_type' => 'credit_card_statement',
            'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)])->assertSessionHas('control_error');
        $this->assertSame(0, CreditCardStatement::where('credit_card_account_id', $otherCard->id)->count());

        $documents = app(CreditCardDocuments::class);
        $documents->execute($statement->id, $statement->parse_run_id);
        $statement->refresh();
        $this->assertSame('draft', $statement->status);
        $this->assertSame([], $statement->issues);
        $this->assertSame('-30.0000', $documents->verifiedRows($statement)[1]['amount']);
        $link = route('workspace.show', ['module' => 'statements', 'tab' => 'Dokumen Kartu Kredit', 'document' => $statement->id]);
        $this->get($link)->assertOk()->assertSee('Synthetic Card')->assertSee('120.0000')->assertSee('Ajukan Review');
        $other = $this->actor('finance_staff', $this->company('OUTSIDEQA'));
        $this->actingAs($other)->get($link)->assertNotFound();
        $this->post($manual, $input + ['file' => UploadedFile::fake()->createWithContent('foreign.csv', $csv)], ['Accept' => 'application/json'])->assertForbidden();

        $endpoint = fn ($action) => route('card-document.transition', [$statement->id, $action]);
        $this->actingAs($maker)->post($endpoint('submit'), ['version' => $statement->version])->assertRedirect();
        $statement->refresh();
        $this->actingAs($maker)->post($endpoint('review'), ['version' => $statement->version])->assertForbidden();
        $this->actingAs($approver)->post($endpoint('approve'), ['version' => $statement->version])->assertSessionHas('control_error');
        $this->actingAs($reviewer)->post($endpoint('review'), ['version' => $statement->version])->assertRedirect();
        $statement->refresh();
        $this->assertSame('reviewed', $statement->status);
        $this->actingAs($approver)->post($endpoint('approve'), ['version' => $statement->version])->assertRedirect();
        $this->assertSame('approved', $statement->refresh()->status);
        $this->assertCount(2, $documents->verifiedRows($statement));
        $this->assertSame($before, DB::table('bank_transactions')->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->expectException(QueryException::class);
        DB::table('credit_card_transactions')->where('credit_card_statement_id', $statement->id)->update(['description' => 'Tampered']);
    }

    public function test_bank_and_account_management_actions_are_visible_and_audited(): void
    {
        $company = $this->company('BANKFORMQA');
        $admin = $this->actor('system_admin', $company);
        $reader = $this->actor('finance_staff', $company);
        $bankPage = route('workspace.show', ['module' => 'master-data', 'tab' => 'Bank']);
        $accountPage = route('workspace.show', ['module' => 'master-data', 'tab' => 'Rekening Bank']);
        $this->actingAs($admin)->get($bankPage)->assertOk()->assertSee('Tambah Bank');
        $this->post(route('master.bank'), ['code' => 'FORMQA', 'name' => 'Synthetic QA Bank', 'is_active' => '1'])->assertRedirect($bankPage);
        $bank = Bank::where('code', 'FORMQA')->sole();
        $this->get($bankPage)->assertOk()->assertSee('Edit Bank')->assertSee(route('master.bank.status', $bank->id));
        $this->get($accountPage)->assertOk()->assertSee('Tambah Rekening')->assertSee(route('intake.account'));
        $details = ['from_master_data' => 1, 'company_id' => $company->id, 'bank_id' => $bank->id,
            'environment' => 'Testing', 'account_number' => '0000001837', 'currency_code' => 'IDR'];
        $this->postJson(route('intake.account'), array_diff_key($details, ['bank_id' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors('bank_id');
        $this->post(route('intake.account'), $details)->assertRedirect($accountPage);
        $account = BankAccount::where('company_id', $company->id)->sole();
        $this->assertSame($bank->id, $account->bank_id);

        $edit = route('workspace.show', ['module' => 'master-data', 'tab' => 'Rekening Bank', 'edit' => $account->id]);
        $this->get($accountPage)->assertOk()->assertSee('Edit Rekening')->assertSee('Nonaktifkan')->assertDontSee($details['account_number']);
        $this->get($edit)->assertOk()->assertSee('Simpan Pemetaan Bank')->assertSee('1837')->assertDontSee($details['account_number']);
        $this->postJson(route('master.bank', $bank->id), ['code' => 'RENAMED', 'name' => 'Synthetic QA Bank', 'is_active' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->post(route('master.bank', $bank->id), ['code' => 'FORMQA', 'name' => 'Synthetic QA Bank Updated', 'is_active' => '1'])->assertRedirect($bankPage);
        $otherBank = Bank::create(['code' => 'LINKQA', 'name' => 'Another synthetic bank', 'is_active' => true]);
        $linkData = ['bank_id' => $otherBank->id, 'expected_bank_id' => $bank->id];
        $this->post(route('master.rekening.link', $account->id), $linkData)->assertRedirect($accountPage);
        $this->post(route('master.rekening.link', $account->id), $linkData)->assertConflict();
        $this->assertSame($otherBank->id, $account->fresh()->bank_id);
        $this->assertSame($account->account_hash, $account->fresh()->account_hash);
        $this->assertSame($account->bank_code, $account->fresh()->bank_code);

        $status = ['is_active' => '0', 'expected_active' => '1'];
        $this->post(route('intake.account.active', $account->id), $status + ['from_master_data' => 1])->assertRedirect($accountPage);
        $this->assertFalse($account->fresh()->is_active);
        $this->post(route('master.bank.status', $bank->id), $status)->assertRedirect($bankPage);
        $this->post(route('master.bank.status', $bank->id), $status)->assertConflict();
        $this->assertFalse($bank->fresh()->is_active);
        $this->post(route('master.bank.status', $bank->id), ['is_active' => '1', 'expected_active' => '0'])->assertRedirect($bankPage);
        $this->assertTrue($bank->fresh()->is_active);

        $this->actingAs($reader)->get($bankPage)->assertOk()->assertSee('Akses lihat saja')->assertDontSee('Tambah Bank');
        $this->get($accountPage)->assertOk()->assertSee('1837')->assertDontSee('Tambah Rekening')->assertDontSee('Edit Rekening');
        $this->get($edit)->assertForbidden();
        $this->post(route('master.bank.status', $bank->id), $status)->assertForbidden();
        $this->post(route('master.rekening.link', $account->id), $linkData)->assertForbidden();
        $this->post(route('intake.account.active', $account->id), $status + ['from_master_data' => 1])->assertForbidden();
        $this->assertDatabaseHas('audit_events', ['action' => 'bank.status_changed', 'entity_id' => (string) $bank->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'bank_account.bank_linked', 'entity_id' => (string) $account->id]);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_only_an_administrator_can_reveal_one_account_number_in_the_current_master_scope(): void
    {
        $company = $this->company('BANKREVEAL');
        $other = $this->company('BANKREVEALPEER');
        $admin = $this->actor('system_admin', $company);
        $reader = $this->actor('finance_staff', $company);
        $bank = Bank::create(['code' => 'REVEALQA', 'name' => 'Synthetic Reveal Bank', 'is_active' => true]);
        $number = '0000098137';
        $otherNumber = '0000076621';
        $fields = ['bank_id' => $bank->id, 'bank_code' => $bank->code, 'environment' => 'Testing', 'currency_code' => 'IDR'];
        $account = BankAccount::create($fields + ['company_id' => $company->id, 'account_number' => $number,
            'last_four' => substr($number, -4), 'account_hash' => hash('sha256', $number)]);
        $peer = BankAccount::create($fields + ['company_id' => $other->id, 'account_number' => $otherNumber,
            'last_four' => substr($otherNumber, -4), 'account_hash' => hash('sha256', $otherNumber)]);
        $params = ['module' => 'master-data', 'tab' => 'Rekening Bank'];
        $page = route('workspace.show', $params);
        $show = route('workspace.show', $params + ['show_account' => $account->id]);
        $showPeer = route('workspace.show', $params + ['show_account' => $peer->id]);

        $this->actingAs($admin)->get($page)->assertOk()
            ->assertSee('Lihat nomor lengkap')->assertDontSee($number)->assertDontSee($otherNumber);
        $this->get($show)->assertOk()->assertSee($number)->assertDontSee($otherNumber)
            ->assertSee('Sembunyikan nomor')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($page)->assertOk()->assertDontSee($number);
        $event = DB::table('audit_events')->where('action', 'bank_account.number_viewed')
            ->where('actor_id', $admin->id)->where('entity_id', (string) $account->id)->sole();
        $this->assertSame($company->id, (int) $event->company_id);
        $this->assertNull($event->after_data);

        $this->post('/context/source', ['source_choice' => 'faros:Testing', 'context_company_id' => $company->id])->assertRedirect();
        $this->get($showPeer)->assertNotFound()->assertDontSee($otherNumber);
        $this->flushSession()->actingAs($reader)->get($page)->assertOk()->assertDontSee('Lihat nomor lengkap')->assertDontSee($number);
        $this->get($show)->assertForbidden()->assertDontSee($number);
    }

    public function test_sensitive_or_unscanned_source_never_creates_document_and_mismatch_blocks_validation(): void
    {
        $company = $this->company();
        $maker = $this->actor('finance_staff', $company);
        $bank = Bank::create(['code' => 'SAMPLE', 'name' => 'Sample Bank', 'is_active' => true]);
        $card = CreditCardAccount::create(['bank_id' => $bank->id, 'company_id' => $company->id, 'environment' => 'Testing',
            'name' => 'Synthetic Card', 'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true]);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('infected', 'clean', 'clean');
        Queue::fake();
        $url = route('card-document.upload');
        $input = ['card_id' => $card->id, 'document_type' => 'credit_card_statement'];
        $this->actingAs($maker)->post($url, $input + ['file' => UploadedFile::fake()->createWithContent('statement.csv', $this->fixture())])
            ->assertSessionHas('control_error');
        $this->post($url, $input + ['file' => UploadedFile::fake()->createWithContent('statement.csv', str_replace('Groceries', '4111-1111-1111-1111', $this->fixture()))])
            ->assertSessionHas('control_error');
        $this->assertSame(0, CreditCardStatement::where('credit_card_account_id', $card->id)->count());
        $this->post($url, $input + ['file' => UploadedFile::fake()->createWithContent('statement.csv', str_replace('purchase,50', 'other,50', $this->fixture()))])->assertRedirect();
        $statement = CreditCardStatement::where('credit_card_account_id', $card->id)->sole();
        app(CreditCardDocuments::class)->execute($statement->id, $statement->parse_run_id);
        $statement->refresh();
        $this->assertContains('CARD_TRANSACTION_UNKNOWN', $statement->issues);
        $this->assertContains('CARD_BALANCE_MISMATCH', $statement->issues);
        $this->post(route('card-document.transition', [$statement->id, 'submit']), ['version' => $statement->version])->assertSessionHas('control_error');
        $this->post(route('card-document.transition', [$statement->id, 'correct']), ['version' => $statement->version, 'card_correction' => [9 => 'purchase']])->assertRedirect();
        $this->assertSame([], $statement->refresh()->issues);
    }

    public function test_manual_bank_upload_checks_scope_and_enters_the_existing_quarantine(): void
    {
        Queue::fake();
        Storage::fake('statements');
        $company = $this->company();
        $maker = $this->actor('finance_staff', $company);
        $account = BankAccount::create(['company_id' => $company->id, 'environment' => 'Testing',
            'bank_code' => 'UPLOAD_QA', 'account_number' => '01234', 'last_four' => '1234',
            'currency_code' => 'IDR', 'account_hash' => str_repeat('b', 64), 'is_active' => true]);
        $manual = route('intake.document.upload');
        $upload = fn () => UploadedFile::fake()->createWithContent('statement.csv', "date,description,credit\n2026-11-01,Synthetic,120\n");
        $this->actingAs($maker)->postJson($manual, ['document_type' => 'unknown'])->assertUnprocessable();
        $input = ['document_type' => 'bank_statement', 'bank_account_id' => $account->id];
        $this->postJson($manual, $input + ['card_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('card_id');
        $otherCompany = $this->company('NOACCESSQA');
        $other = $this->actor('finance_staff', $otherCompany);
        $this->actingAs($other)->post($manual, $input + ['file' => $upload()], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($maker)->post('/context/source', ['source_choice' => 'faros:Production'])
            ->assertRedirectToRoute('context.index')->assertSessionHas('control_error');
        $this->post('/context/source', ['source_choice' => 'faros'])->assertRedirect();
        $revision = session(\App\Services\GlobalSourceContext::KEY)['revision'];
        $outsidePartition = BankAccount::create(['company_id' => $company->id, 'environment' => 'Production',
            'bank_code' => 'UPLOAD_OTHER_PARTITION', 'account_number' => '02345', 'last_four' => '2345',
            'currency_code' => 'IDR', 'account_hash' => str_repeat('c', 64), 'is_active' => true]);
        $this->post($manual, array_replace($input, ['bank_account_id' => $outsidePartition->id, 'file' => $upload(),
            '_source_revision' => $revision]), ['Accept' => 'application/json'])->assertNotFound();
        $this->post('/context/source', ['source_choice' => 'faros'])->assertRedirect();
        $this->post($manual, $input + ['file' => $upload(), '_source_revision' => $revision], ['Accept' => 'application/json'])->assertStatus(409);
        $revision = session(\App\Services\GlobalSourceContext::KEY)['revision'];
        $response = $this->post($manual, $input + ['file' => $upload(), '_source_revision' => $revision], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('scan_status', 'pending')->assertJsonPath('status', 'quarantined');
        $import = StatementImport::findOrFail($response->json('id'));
        Storage::disk('statements')->assertExists($import->private_path);
        $this->assertSame($account->id, $import->bank_account_id);
        $this->assertDatabaseHas('audit_events', ['action' => 'import.received', 'entity_id' => $import->id]);
    }

    private function fixture(): string
    {
        return <<<'CSV'
issuer,SAMPLE
card_last_four,0073
currency,IDR
period_start,2026-11-01
period_end,2026-11-30
previous_balance,100
statement_balance,120
transaction_date,posting_date,description,reference,type,amount,currency
2026-11-08,,Groceries,REF1,purchase,50,IDR
2026-11-10,,Payment,REF2,payment,30,IDR
CSV;
    }
}
