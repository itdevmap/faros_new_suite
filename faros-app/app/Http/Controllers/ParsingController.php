<?php

namespace App\Http\Controllers;

use App\Models\BankStatement;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Parsing\ParsingProgress;
use App\Services\Parsing\PdfPreview;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\Parsing\StatementWorkflowView;
use App\Support\OperationMessage;
use App\Support\StatementPage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ParsingController extends Controller
{
    public function inventory(Request $r, string $module, string $run)
    {
        abort_unless(config('v2.inventory') && $module === 'statements', 404);
        $record = StatementParseRun::findOrFail($run);
        $this->source($r, $record->statement_import_id, 'bank.statement.view');
        $filter = $r->validate(['disposition' => ['nullable', 'in:ACCEPTED,REJECTED,DUPLICATE,UNRESOLVED,NON_TRANSACTION']]);
        try {
            $inventory = app(\App\Services\Parsing\RowInventory::class)->view($r->user(), $run, $filter['disposition'] ?? null);
        } catch (DomainException) {
            abort(409, 'Inventaris belum tersedia atau bukti integritas memerlukan pemeriksaan. Dokumen asli dan riwayat tetap dipertahankan.');
        }
        return view('workspace.pages.import-inventory', $inventory + ['operational' => true, 'definition' => config('faros.modules.statements'), 'module' => 'statements', 'tab' => 'Riwayat', 'environment' => $inventory['source']->environment, 'preview' => ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString()]]);
    }

    private function source(Request $r, string $id, string $permission): StatementImport
    {
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), $permission);
        if (! $ids) {
            $access->authorize($r->user(), $permission);
        }
        $source = StatementImport::whereIn('company_id', $ids)->find($id);
        if (! $source) {
            app(AuditTrailService::class)->append('statements', 'access.denied', 'statement_import', $id, $r->user()->id, after: ['reason_code' => 'scope_or_missing']);
            abort(404);
        }

        return $source;
    }

    public function requestParse(Request $r, string $import)
    {
        $source = $this->source($r, $import, 'bank.statement.upload');
        $tab = StatementPage::dialogReturnTab($r) ?? 'Email Inbox';
        $url = StatementPage::documentUrl($source->id, $tab, true, [
            'environment' => $source->environment,
            'document_detail' => $r->boolean('return_to_detail') ? 1 : null,
        ]);
        $input = $r->only('request_key', 'mapping');
        if (is_array($input['mapping']['columns'] ?? null)) {
            $input['mapping']['columns'] = array_filter($input['mapping']['columns'], fn ($v) => $v !== null && $v !== '');
        }
        try {
            $run = app(StatementParsing::class)->request($r->user(), $source->id, $input);
        } catch (DomainException $e) {
            return $this->failure($r, $e, $url);
        }

        return redirect()->to($url)
            ->with('status', 'Parsing telah mengantre atau sudah diminta sebelumnya. Periksa progres aktual dan hasil validasi sumber.');
    }

    public function status(Request $r, string $run)
    {
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), 'bank.statement.view');
        if (! $ids) {
            $access->authorize($r->user(), 'bank.statement.view');
        }
        $record = StatementParseRun::whereIn('statement_import_id', StatementImport::select('id')->whereIn('company_id', $ids))->findOrFail($run);
        $source = $this->source($r, $record->statement_import_id, 'bank.statement.view');
        $statement = BankStatement::where('statement_parse_run_id', $record->id)->value('id');

        return response()->json(array_merge(['id' => $record->id, 'status' => $record->status, 'pages_done' => $record->pages_done, 'pages_total' => $record->pages_total, 'error_code' => $record->error_code, 'error_message' => OperationMessage::forCode($record->error_code), 'statement_id' => $statement], app(ParsingProgress::class)->forRun($record)))->header('Cache-Control', 'no-store, private');
    }

    public function preview(Request $r, string $import, int $page)
    {
        $source = $this->source($r, $import, 'bank.statement.view');
        try {
            $path = app(PdfPreview::class)->render($source, $page);
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('statements', 'preview.blocked', 'statement_import', $source->id, $r->user()->id, $source->company_id, after: ['reason_code' => preg_match('/^(PARSER|INTAKE)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'PARSER_PREVIEW_FAILED']);
            abort(409, 'Preview belum tersedia; gunakan download dokumen bersih atau periksa integritas sumber.');
        }
        app(AuditTrailService::class)->append('statements', 'statement.page_viewed', 'statement_import', $source->id, $r->user()->id, $source->company_id, after: ['checksum' => $source->checksum, 'counts' => ['page' => $page]]);

        return response()->file($path, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function statement(Request $r, string $id, string $permission): BankStatement
    {
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), $permission);
        if (! $ids) {
            $access->authorize($r->user(), $permission);
        }$s = BankStatement::whereIn('company_id', $ids)->find($id);
        if (! $s) {
            app(AuditTrailService::class)->append('statements', 'access.denied', 'bank_statement', $id, $r->user()->id, after: ['reason_code' => 'scope_or_missing']);
            abort(404);
        }

        return $s;
    }

    public function correct(Request $r, string $statement)
    {
        $s = $this->statement($r, $statement, 'bank.statement.upload');
        $version = $r->validate(['version' => ['required', 'integer', 'min:1']])['version'];

        return $this->action($r, $s, fn () => app(StatementWorkflow::class)->correct($r->user(), $s->id, (int) $version, $r->only('reason_code', 'changes')));
    }

    public function submit(Request $r, string $statement)
    {
        return $this->transition($r, $statement, 'bank.statement.upload', 'submit');
    }

    public function review(Request $r, string $statement)
    {
        return $this->transition($r, $statement, 'bank.statement.review', 'review');
    }

    public function returnToMaker(Request $r, string $statement)
    {
        return $this->transition($r, $statement, 'bank.statement.review', 'returnToMaker');
    }

    public function approve(Request $r, string $statement)
    {
        return $this->transition($r, $statement, 'bank.statement.approve', 'approve');
    }

    private function transition(Request $r, string $id, string $permission, string $method)
    {
        $s = $this->statement($r, $id, $permission);
        $version = $r->validate(['version' => ['required', 'integer', 'min:1']])['version'];

        return $this->action($r, $s, fn () => app(StatementWorkflow::class)->{$method}($r->user(), $s->id, (int) $version));
    }

    private function action(Request $r, BankStatement $s, callable $callback)
    {
        $tab = StatementPage::dialogReturnTab($r);
        $action = $r->route()?->getName();
        if ($tab === null && in_array($action, ['statement.submit', 'statement.correct'], true)) {
            $tab = 'Email Inbox';
        }
        $scope = ['environment' => $s->environment] + $r->validate([
            'workflow_stage' => ['nullable', Rule::in(array_keys(StatementWorkflowView::QUEUES))],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'account_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $url = $tab === null
            ? StatementPage::reviewUrl($s->id, $scope)
            : StatementPage::documentUrl($s->statement_import_id, $tab, $r->boolean('return_inspection'), [
                'document_detail' => $r->boolean('return_to_detail') ? 1 : null,
            ] + $scope);

        try {
            $callback();
        } catch (DomainException $e) {
            return $this->failure($r, $e, $url);
        }

        $message = match ($action) {
            'statement.submit' => 'Dokumen sudah diajukan. Reviewer dapat membuka antrean Menunggu review.',
            'statement.review' => 'Review bukti tersimpan. Dokumen masuk antrean Menunggu approval.',
            'statement.return' => 'Dokumen dikembalikan ke maker untuk diperbaiki.',
            'statement.approve' => 'Dokumen disetujui dan siap digunakan untuk rekonsiliasi bank.',
            default => 'Koreksi dokumen tersimpan.',
        };

        return redirect()->to($tab === null ? StatementPage::reviewQueueUrl($scope) : $url)->with('status', $message);
    }

    private function failure(Request $r, DomainException $e, string $url)
    {
        app(AuditTrailService::class)->append('statements', 'operation.rejected', 'statement_processing', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^(STATEMENT|PARSER|INTAKE|DECIMAL|APPROVAL)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'STATEMENT_POLICY_REJECTED']);

        return redirect()->to($url)->with('control_error', OperationMessage::forCode($e->getMessage()));
    }
}
