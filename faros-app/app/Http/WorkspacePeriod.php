<?php

namespace App\Http;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\Reconciliation\ApSourceSettlement;
use App\Services\Reconciliation\ArReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class WorkspacePeriod
{
    public const SESSION_KEY = 'faros.workspace_period';

    public const DOCUMENT_SESSION_KEY = 'faros.document_period';

    public static function supports(string $module, string $tab): bool
    {
        return in_array($module, ['ar', 'ap', 'ar-ap-bank'], true) || ($module === 'bank' && in_array($tab, ['Matching', 'Bank-to-GL'], true));
    }

    public static function query(string $module, array $period): array
    {
        return in_array($module, ['bank', 'ar-ap-bank'], true)
            ? ['period_start' => $period['from'], 'period_end' => $period['to']]
            : ['date_from' => $period['from'], 'date_to' => $period['to']];
    }

    public static function rememberAnalysis(Request $request, array $range): void
    {
        $from = $range['date_from'] ?? $range['analysis_from'] ?? null;
        $to = $range['date_to'] ?? $range['analysis_to'] ?? null;
        if (! isset($from, $to)) {
            return;
        }
        $current = $request->session()->get(self::DOCUMENT_SESSION_KEY)
            ?? $request->session()->get(self::SESSION_KEY);
        // Executing the available part of a month must not shrink the selected view month.
        if (isset($current['from'], $current['to']) && ! isset($range['date_from'], $range['date_to'])
            && $request->isMethod('post') && $current['from'] <= $from && $current['to'] >= $to) {
            return;
        }
        if (($current['from'] ?? null) === $from && ($current['to'] ?? null) === $to) {
            $request->session()->put(self::DOCUMENT_SESSION_KEY, $current);

            return;
        }
        $request->session()->put(self::DOCUMENT_SESSION_KEY, [
            'mode' => 'range', 'from' => $from, 'to' => $to, 'pinned' => false,
        ]);
    }

    /** Resolve the visible month before selecting or caching an AR/AP display, never queue analysis. */
    public static function documentFilters(Request $request, string $module, array $filters): array
    {
        // Direct document/workflow links already carry a precise business context.
        // Preserve it when there is no selected display range to inherit.
        if ($request->anyFilled(['handoff_id', 'document_key', 'selected', 'case_id', 'task_id', 'holding_case_id'])) {
            return $filters;
        }
        foreach (['date_from', 'date_to', 'analysis_from', 'analysis_to'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                return $filters;
            }
        }
        $anchor = $filters['cutoff'] ?? null;
        if ($anchor === null) {
            $ids = app(AccessControl::class)->companyIds($request->user(), $module.'.view');
            if (! $ids) {
                return $filters;
            }
            $sources = SapDataSource::select('id')->whereIn('company_id', $ids)
                ->where('is_active', true)->where('environment', $filters['environment'] ?? config('faros.data_partition'))
                ->when($filters['source_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
                ->when($filters['company_id'] ?? null, fn ($query, $id) => $query->where('company_id', $id));
            $objects = app($module === 'ar' ? ArReconciliation::class : ApSourceSettlement::class)->requiredObjects();
            $snapshot = SapSnapshot::whereIn('sap_data_source_id', $sources)
                ->withRequiredObjects($objects)
                ->when($filters['snapshot_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
                ->inPublicationOrder()->first();
            $anchor = $snapshot?->period_end;
        }
        $today = CarbonImmutable::today('Asia/Jakarta');
        $month = CarbonImmutable::parse($anchor ?? $today->toDateString(), 'Asia/Jakarta');
        $period = ['mode' => 'month', 'from' => $month->startOfMonth()->toDateString(),
            'to' => min($month->endOfMonth()->toDateString(), $today->toDateString()), 'pinned' => false];
        $request->session()->put(self::DOCUMENT_SESSION_KEY, $period);
        $request->attributes->set('faros.workspace_period', $period);
        $query = self::query($module, $period);
        $request->query->add($query);

        return array_replace($filters, $query);
    }

    public static function documentQuery(Request $request): array
    {
        $period = $request->session()->get(self::DOCUMENT_SESSION_KEY)
            ?? $request->session()->get(self::SESSION_KEY);

        return isset($period['from'], $period['to']) ? self::query('ar', $period) : [];
    }

    public static function apply(Request $request, string $module, string $tab): void
    {
        if ($module === 'ar-ap-bank') {
            $period = $request->session()->get(self::SESSION_KEY);
            if (! ($period['pinned'] ?? false)) {
                $period = $request->session()->get('faros.invoice_bank_period') ?? $period;
            }
            if ($request->anyFilled(['period_start', 'period_end'])) {
                $request->attributes->set('faros.workspace_period', ['pinned' => $period['pinned'] ?? false]);
            } else {
                $period = isset($period['from'], $period['to']) ? $period : self::currentBankMonth();
                $request->attributes->set('faros.workspace_period', $period);
                $request->query->add(self::query($module, $period));
            }

            return;
        }
        // Findings keeps its GET header contract; share only the initial date range.
        if ($module === 'bank' && $tab === 'Selisih & Issue') {
            if (! $request->anyFilled(['period_start', 'period_end', 'snapshot_id', 'cutoff', 'bank_transaction_id', 'case_id', 'document_period'])) {
                $period = $request->session()->get(self::SESSION_KEY);
                if (! ($period['pinned'] ?? false) || ! isset($period['from'], $period['to'])) {
                    $period = self::currentBankMonth();
                }
                $request->query->add(self::query('bank', $period));
            }

            return;
        }
        if (! self::supports($module, $tab)) {
            return;
        }

        $documents = in_array($module, ['ar', 'ap'], true);
        $documentPeriod = $documents ? $request->session()->get(self::DOCUMENT_SESSION_KEY) : null;
        $period = $documentPeriod ?? $request->session()->get(self::SESSION_KEY, ['pinned' => true]);
        // A bank link with explicit SAP evidence or dates has its own window.
        // Keep the pinned period for normal workspace navigation.
        if ($module === 'bank' && $request->anyFilled(['snapshot_id', 'cutoff', 'period_start', 'period_end', 'bank_transaction_id', 'gl_key', 'case_id'])) {
            $request->attributes->set('faros.workspace_period', ['pinned' => $period['pinned'] ?? true]);

            return;
        }
        if ($module === 'bank' && (! ($period['pinned'] ?? false) || ! isset($period['from'], $period['to']))) {
            $period = self::currentBankMonth() + ['pinned' => $period['pinned'] ?? true];
            $request->attributes->set('faros.workspace_period', $period);
            $request->query->add(self::query('bank', $period));

            return;
        }
        $request->attributes->set('faros.workspace_period', $period);
        if ($documents && $request->anyFilled(['date_from', 'date_to', 'analysis_from', 'analysis_to'])) {
            return;
        }
        if (($documentPeriod !== null || ($period['pinned'] ?? false)) && isset($period['from'], $period['to'])) {
            $request->query->add(self::query($module, $period));
        }
    }

    private static function currentBankMonth(): array
    {
        $today = CarbonImmutable::today('Asia/Jakarta');

        return ['mode' => 'month', 'from' => $today->startOfMonth()->toDateString(), 'to' => $today->toDateString()];
    }
}
