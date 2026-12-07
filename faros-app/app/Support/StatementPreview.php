<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/** Presentation fixtures only; no mail client, file ingestion, OCR or business persistence. */
class StatementPreview
{
    public function data(): ?array
    {
        if (! app()->environment(['local', 'testing'])) {
            return null;
        }

        try {
            $data = json_decode(file_get_contents(resource_path('data/statement-preview.json')), true, flags: JSON_THROW_ON_ERROR);
            if (($data['fixture_type'] ?? '') !== 'synthetic_statement_ui_only') {
                return null;
            }
            $data['summary'] = [
                'new' => count(array_filter($data['messages'], fn ($row) => $row['status'] === 'Baru')),
                'ocr_review' => count(array_filter($data['documents'], fn ($row) => $row['needs_review'])),
                'mapping' => count(array_filter($data['messages'], fn ($row) => count(array_filter($row['attachments'], fn ($file) => in_array($file['format'], ['CSV', 'XLSX']))))),
                'approved' => null,
            ];
            // Private resources: only the gated authenticated HTML carries these tiny synthetic samples.
            // No public dummy assets, new download endpoint, arbitrary paths, or relaxed frame headers.
            foreach (['pdf' => 'application/pdf', 'csv' => 'text/csv', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'svg' => 'image/svg+xml'] as $format => $mime) {
                $data['samples'][$format] = ['mime' => $mime, 'name' => 'statement-synthetic.'.$format, 'base64' => base64_encode(file_get_contents(resource_path('fixtures/statements/statement-synthetic.'.$format)))];
            }

            return $data;
        } catch (\Throwable) {
            Log::warning('Local Statements UI fixture unavailable. Showing foundation empty state.');

            return null;
        }
    }
}
