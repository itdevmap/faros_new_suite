<?php

namespace App\Support;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\Intake\CreditCardDocuments;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Normalizes presentation only; no fixture can become a financial document. */
class StatementPage
{
    public const VIEW = 'workspace.pages.statements';

    private const DIALOG_TABS = ['Email Inbox', 'Riwayat'];

    public static function documentUrl(string $import, string $tab, bool $inspect = false, array $scope = [], ?string $anchor = null, ?string $statementId = null): string
    {
        $tab = in_array($tab, self::DIALOG_TABS, true) ? $tab : 'Email Inbox';
        $parameters = ['module' => 'statements', 'tab' => $tab, 'import_id' => $import]
            + ($inspect ? ['inspect' => 1] + Arr::only($scope, ['document_detail']) : ['document_detail' => 1])
            + Arr::only($scope, ['environment', 'company_id', 'account_id', 'status', 'origin', 'q', 'page']);
        if ($statementId !== null) {
            $parameters += ['statement_id' => $statementId, 'rows_page' => 1];
        }

        return route('workspace.show', $parameters)
            .'#'.($anchor ?? ($tab === 'Riwayat' ? 'statement-history-detail' : ($inspect ? 'inbox-document-inspection' : 'inbox-document-detail')));
    }

    public static function reviewUrl(string $statement, array $scope = []): string
    {
        return self::reviewQueueUrl(['statement_id' => $statement] + $scope).'#statement-review-details';
    }

    public static function reviewQueueUrl(array $scope = []): string
    {
        return route('workspace.show', ['module' => 'statements', 'tab' => 'Review & Approval']
            + Arr::only($scope, ['statement_id', 'environment', 'workflow_stage', 'company_id', 'account_id', 'page']));
    }

    public static function dialogReturnTab(Request $request): ?string
    {
        $data = $request->validate(['return_tab' => ['nullable', Rule::in(self::DIALOG_TABS)]]);

        return $data['return_tab'] ?? ($request->boolean('inbox') ? 'Email Inbox' : null);
    }

    public static function tab(string $tab): string
    {
        return config('faros.modules.statements.tab_aliases', [])[$tab] ?? $tab;
    }

    public static function routes(array $definition): array
    {
        return array_merge($definition['tabs'], $definition['inbox_tools']);
    }

    public static function navigationFor(User $user, array $definition): array
    {
        $access = app(AccessControl::class);
        $canViewCards = (bool) $access->companyIds($user, CreditCardDocuments::VIEW);
        $canViewBank = $access->allows($user, 'admin.companies') || $access->allows($user, 'admin.email')
            || $access->allows($user, 'bank.statement.view') || $access->companyIds($user, 'bank.statement.view');

        $definition['tabs'] = $canViewBank ? $definition['tabs'] : [$definition['tabs'][0]];
        $definition['inbox_tools'] = array_values(array_filter($definition['inbox_tools'], fn ($tool) => match ($tool) {
            $definition['credit_card_tab'] => $canViewCards,
            'Upload Manual' => $canViewBank || $canViewCards,
            default => $canViewBank,
        }));

        return $definition;
    }

    public static function uploadType(Request $request, array $definition, string $tab): string
    {
        if ($tab !== 'Upload Manual') {
            return 'bank_statement';
        }
        $type = $request->query('document_type', 'bank_statement');
        abort_unless(in_array($type, ['bank_statement', 'credit_card_statement'], true), 404);
        abort_if($type === 'credit_card_statement' && ! in_array($definition['credit_card_tab'], $definition['inbox_tools'], true), 403);

        return $type;
    }

    public function operational(array $data): array
    {
        $messages = [];
        $inboxImports = $data['tab'] === 'Email Inbox' && $data['inboxKind'] === 'bank' ? $data['imports'] : [];
        foreach ($inboxImports as $i) {
            $url = self::documentUrl($i->id, 'Email Inbox', scope: request()->query());
            $workflow = $data['workflowHistory'][$i->id]['state'] ?? null;
            $status = match (true) {
                $workflow === 'changes_requested' => 'Perlu perbaikan',
                $workflow === 'draft' && $i->scan_status === 'clean' => $data['workflowHistory'][$i->id]['action'] === 'submit' ? 'Siap diajukan' : 'Perlu pemeriksaan',
                $i->scan_status === 'blocked' => 'Scan terhambat',
                $i->scan_status === 'scanning' => 'Sedang diperiksa',
                $i->scan_status === 'pending' => 'Menunggu scan',
                $i->scan_status === 'clean' && $i->latestParseRun?->status === 'failed' => 'Parsing gagal',
                $i->scan_status === 'clean' && in_array($i->latestParseRun?->status, ['queued', 'running'], true) => 'Sedang diproses',
                default => OperationMessage::status($i->status),
            };
            $messages[] = ['id' => $i->id, 'sender' => $i->source === 'gmail' ? 'Lampiran Gmail' : 'Upload manual', 'subject' => $i->original_filename ?? strtoupper($i->format).' #'.substr($i->id, 0, 8), 'received' => $i->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i'), 'status' => $status, 'format' => strtoupper($i->format), 'url' => $url];
        }
        $data['statementPage'] = ['schema' => 'faros.statements.v3.1', 'label' => 'DATA OPERASIONAL FAROS', 'note' => 'Dokumen privat · sumber dan hak akses terpilih', 'messages' => $messages, 'document' => $data['selectedEvidence']['result']['metadata'] ?? null, 'example_rows' => [], 'description' => 'Lampiran dihubungkan ke dokumen privat. Isi badan email tidak disimpan pada workspace ini.'];

        return $data;
    }

}
