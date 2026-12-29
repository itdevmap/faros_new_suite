<?php

namespace App\Http\Controllers;

use App\Services\Reconciliation\InvoiceBankWorkspace;
use Illuminate\Http\Request;

class InvoiceBankWorkspaceController extends Controller
{
    public function page(Request $request)
    {
        $flags = $request->validate(['invoice_bank_content' => 'sometimes|boolean', 'invoice_bank_revision' => 'nullable|string|max:100']);
        $deferred = ! $request->boolean('invoice_bank_content');
        if (! $deferred) {
            abort_unless((string) ($flags['invoice_bank_revision'] ?? '') === (string) ($request->attributes->get('faros.context')['revision'] ?? ''), 409);
        }
        $request->query->remove('invoice_bank_content');
        $request->query->remove('invoice_bank_revision');
        $request->server->set('QUERY_STRING', http_build_query($request->query()));
        $reader = app(InvoiceBankWorkspace::class);
        $options = $reader->options($request->user(), $request->only('company_id', 'source_id', 'environment', 'period_start', 'period_end',
            'document_module', 'bank_status', 'resolution', 'currency', 'q', 'page', 'per_page'));
        if ($sourceId = $request->attributes->get('faros.context')['source_id'] ?? null) {
            $options['sources'] = $options['sources']->where('id', $sourceId)->values();
        }
        $data = $deferred ? null : $reader->read($request->user(), $options);

        return response()->view('workspace.pages.invoice-bank', [
            ...$options, 'f' => $options['filters'], 'module' => 'ar-ap-bank', 'workspaceModule' => 'ar-ap-bank',
            'tab' => 'Invoice & Bank', 'operational' => true, 'preview' => [], 'invoiceBank' => $data,
            'invoiceBankDeferred' => $deferred,
            'invoiceBankLoadUrl' => route('workspace.show', ['module' => 'ar-ap-bank'] + $options['filters'] + [
                'invoice_bank_content' => 1, 'invoice_bank_revision' => $request->attributes->get('faros.context')['revision'] ?? '',
            ]),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }
}
