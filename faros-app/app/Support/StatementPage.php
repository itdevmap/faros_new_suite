<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

/** Normalizes presentation only; no fixture can become a financial document. */
class StatementPage
{
    public const VIEW = 'workspace.pages.statements';

    public function operational(array $data): array
    {
        $messages = [];
        foreach ($data['imports'] as $i) {
            $messages[] = ['id' => $i->id, 'sender' => $i->source === 'gmail' ? 'Lampiran Gmail' : 'Upload manual', 'subject' => $i->original_filename ?? strtoupper($i->format).' #'.substr($i->id, 0, 8), 'received' => $i->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i'), 'status' => OperationMessage::status($i->status), 'format' => strtoupper($i->format), 'url' => request()->fullUrlWithQuery(['tab' => 'Email Inbox', 'import_id' => $i->id, 'statement_id' => null, 'pdf_page' => null, 'rows_page' => null])];
        }
        $data['statementPage'] = ['schema' => 'faros.statements.v3.1', 'label' => 'DATA OPERASIONAL FAROS', 'note' => 'Dokumen privat · sumber dan hak akses terpilih', 'messages' => $messages, 'document' => $data['selectedEvidence']['result']['metadata'] ?? null, 'example_rows' => [], 'description' => 'Lampiran dihubungkan ke dokumen privat. Isi badan email tidak disimpan pada workspace ini.'];

        return $data;
    }

    public function fixture(array $definition, string $tab, ?array $preview, ?array $intake): array
    {
        $empty = fn ($per = 15) => new LengthAwarePaginator([], 0, $per, 1, ['path' => request()->url(), 'query' => request()->query()]);
        $messages = [];
        foreach ($intake['messages'] ?? [] as $m) {
            $messages[] = ['id' => $m['id'], 'sender' => $m['sender'], 'subject' => $m['subject'], 'received' => $m['received_date'].' '.$m['received_time'], 'status' => $m['status'].' · contoh', 'format' => implode('/', array_unique(array_column($m['attachments'], 'format'))), 'url' => route('workspace.show', ['module' => 'statements', 'tab' => 'PDF OCR Review'])];
        }
        $filter = validator(request()->only('q', 'origin', 'status'), [
            'q' => ['nullable', 'string', 'max:36', 'regex:/^[A-Za-z0-9-]*$/D'],
            'origin' => ['nullable', 'in:gmail,manual'], 'status' => ['nullable', 'in:quarantined,ready,rejected'],
        ])->validate();
        $messages = array_values(array_filter($messages, fn ($m) =>
            (empty($filter['q']) || str_starts_with(strtolower($m['id']), strtolower($filter['q'])))
            && ($filter['origin'] ?? '') !== 'manual'
            && (empty($filter['status']) || $filter['status'] === (str_starts_with($m['status'], 'Imported') ? 'ready' : 'quarantined'))
        ));
        $document = $messages ? ($intake['documents']['DOC1'] ?? null) : null;

        return ['module' => 'statements', 'definition' => $definition, 'tab' => $tab, 'preview' => $preview, 'operational' => false, 'manage' => false, 'emailAdmin' => false, 'companies' => collect(), 'accounts' => collect(), 'imports' => $empty(), 'connections' => collect(), 'fetchRuns' => collect(), 'sources' => collect(), 'filters' => [], 'uploadAccounts' => collect(), 'uploadIds' => [], 'environment' => 'Testing', 'parseDocuments' => collect(), 'selectedImport' => null, 'selectedStatement' => null, 'parseRuns' => collect(), 'selectedEvidence' => null, 'parseError' => null, 'canParse' => false, 'canCorrect' => false, 'actionAbilities' => [], 'parsedRows' => $empty(20), 'pdfPage' => 1,
            'statementPage' => ['schema' => 'faros.statements.v3.1', 'label' => 'SIMULASI LOKAL', 'note' => 'Contoh presentasi, bukan email/OCR/scan atau approval riil', 'messages' => $messages, 'document' => $document, 'example_rows' => $document['rows'] ?? [], 'description' => 'Contoh inbox dan ekstraksi lokal. Tidak ada dokumen finansial atau proses operasional dari fixture.']];
    }
}
