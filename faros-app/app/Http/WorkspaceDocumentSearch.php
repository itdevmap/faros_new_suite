<?php

namespace App\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class WorkspaceDocumentSearch
{
    public const FILTERS = [
        'company_id', 'source_id', 'snapshot_id', 'environment', 'balance_basis', 'cutoff', 'currency',
        'evidence_type', 'card_hash', 'matching_status', 'balance_finding', 'due_state', 'aging_bucket', 'date_from', 'date_to', 'analysis_from', 'analysis_to',
        'payment_from', 'payment_to', 'amount_min', 'amount_max', 'sap_status', 'workflow_status',
        'sort', 'direction', 'per_page', 'payment_state',
    ];

    public function query(Request $request, string $module, ?string $token): ?string
    {
        $stored = $token ? $request->session()->get($module.'.private_search.'.$token) : null;

        return is_array($stored) && ($stored['revision'] ?? null) === $this->revision($request)
            ? $stored['query']
            : null;
    }

    public function redirect(Request $request, string $module, string $tab, array $filters, ?string $query): RedirectResponse
    {
        $route = ['module' => $module, 'tab' => $tab, 'balance_basis' => $filters['balance_basis'] ?? 'snapshot']
            + Arr::only($filters, self::FILTERS);
        $query = trim($query ?? '');
        if ($query !== '') {
            $key = $module.'.private_search';
            $stored = array_slice($request->session()->get($key, []), -4, null, true);
            $route['search'] = (string) Str::uuid();
            $stored[$route['search']] = ['query' => $query, 'revision' => $this->revision($request)];
            $request->session()->put($key, $stored);
        }

        return redirect()->route('workspace.show', $route);
    }

    private function revision(Request $request): ?string
    {
        return $request->attributes->get('faros.context')['revision'] ?? null;
    }
}
