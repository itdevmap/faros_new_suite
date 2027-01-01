<?php

namespace App\Services\Closing;

use App\Models\Company;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GlobalSourceContext;

class ClosingAccess
{
    public const TABS = ['cash-flow' => 'Cash Flow', 'profit-loss' => 'Profit & Loss', 'coa-trend' => 'Tren COA'];

    public function companies(User $actor, ?string $tab = null): array
    {
        $acl = app(AccessControl::class);
        $ids = $acl->companyIds($actor, 'closing.view');
        if ($tab !== null) {
            $ids = array_values(array_intersect($ids, $acl->companyIds($actor, $this->permission($tab))));
        }

        return $ids;
    }

    public function permission(string $tab): string
    {
        abort_unless(isset(self::TABS[$tab]), 404);

        return 'closing.'.str_replace('-', '_', $tab).'.view';
    }

    public function authorize(User $actor, string $tab, array $ids, bool $detail = false): void
    {
        $acl = app(AccessControl::class);
        if (! $ids) {
            $acl->authorize($actor, 'closing.view');
        }
        foreach ($ids as $id) {
            $acl->authorize($actor, 'closing.view', $id);
            $acl->authorize($actor, $this->permission($tab), $id);
            if ($detail) {
                $acl->authorize($actor, 'closing.detail.view', $id);
            }
        }
    }

    public function scope(User $actor, string $tab, array $requested): array
    {
        $context = app(GlobalSourceContext::class)->current();
        abort_unless($context && $context['mode'] === 'operational', 409, 'Pilih sumber operasional global sebelum membuka Closing.');
        $allowed = $this->companies($actor, $tab);
        $this->authorize($actor, $tab, $requested ?: $allowed);
        $ids = $requested ?: $allowed;
        if ($context['company_id']) {
            abort_if(array_diff($requested, [(int) $context['company_id']]), 409, 'SBU berbeda dari sumber global.');
            $ids = array_values(array_intersect($ids, [(int) $context['company_id']]));
        }
        abort_unless($ids, 403, 'Tidak ada SBU yang berhak diakses.');

        return ['ids' => $ids, 'environment' => $context['environment'], 'source_id' => $context['source_id'],
            'companies' => Company::whereIn('id', $ids)->orderBy('company_code')->get(['id', 'company_code', 'company_name'])];
    }
}
