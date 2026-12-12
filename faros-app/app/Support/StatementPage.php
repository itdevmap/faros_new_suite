<?php

namespace App\Support;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\Intake\CreditCardDocuments;
use Illuminate\Http\Request;

/** Normalizes presentation only; no fixture can become a financial document. */
class StatementPage
{
    public const VIEW = 'workspace.pages.statements';

    public static function tab(string $tab): string
    {
        return config('faros.modules.statements.tab_aliases', [])[$tab] ?? $tab;
    }


    public static function tabsFor(User $user, array $definition): array
    {
        $canViewCards = app(AccessControl::class)->companyIds($user, CreditCardDocuments::VIEW);

        return array_values(array_filter($definition['tabs'], fn ($tab) => $tab !== $definition['credit_card_tab'] || $canViewCards));
    }

    public static function uploadType(Request $request, array $definition, string $tab): string
    {
        if ($tab !== 'Upload Manual') {
            return 'bank_statement';
        }
        $type = $request->query('document_type', 'bank_statement');
        abort_unless(in_array($type, ['bank_statement', 'credit_card_statement'], true), 404);
        abort_if($type === 'credit_card_statement' && ! in_array($definition['credit_card_tab'], $definition['tabs'], true), 403);

        return $type;
    }

    public function operational(array $data): array
    {
        $messages = [];
        foreach ($data['imports'] as $i) {
            $messages[] = ['id' => $i->id, 'sender' => $i->source === 'gmail' ? 'Lampiran Gmail' : 'Upload manual', 'subject' => $i->original_filename ?? strtoupper($i->format).' #'.substr($i->id, 0, 8), 'received' => $i->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i'), 'status' => OperationMessage::status($i->status), 'format' => strtoupper($i->format), 'url' => request()->fullUrlWithQuery(['tab' => 'Email Inbox', 'import_id' => $i->id, 'statement_id' => null, 'pdf_page' => null, 'rows_page' => null])];
        }
        $data['statementPage'] = ['schema' => 'faros.statements.v3.1', 'label' => 'DATA OPERASIONAL FAROS', 'note' => 'Dokumen privat · sumber dan hak akses terpilih', 'messages' => $messages, 'document' => $data['selectedEvidence']['result']['metadata'] ?? null, 'example_rows' => [], 'description' => 'Lampiran dihubungkan ke dokumen privat. Isi badan email tidak disimpan pada workspace ini.'];

        return $data;
    }

}
