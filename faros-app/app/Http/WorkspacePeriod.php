<?php

namespace App\Http;

use Illuminate\Http\Request;

class WorkspacePeriod
{
    public const SESSION_KEY = 'faros.workspace_period';

    public const DOCUMENT_SESSION_KEY = 'faros.document_period';

    public static function supports(string $module, string $tab): bool
    {
        return in_array($module, ['ar', 'ap'], true) || ($module === 'bank' && $tab === 'Matching');
    }

    public static function query(string $module, array $period): array
    {
        return $module === 'bank'
            ? ['period_start' => $period['from'], 'period_end' => $period['to']]
            : ['date_from' => $period['from'], 'date_to' => $period['to']];
    }

    public static function rememberAnalysis(Request $request, array $range): void
    {
        if (isset($range['analysis_from'], $range['analysis_to'])) {
            $request->session()->put(self::DOCUMENT_SESSION_KEY, [
                'mode' => 'range', 'from' => $range['analysis_from'], 'to' => $range['analysis_to'], 'pinned' => false,
            ]);
        }
    }

    public static function apply(Request $request, string $module, string $tab): void
    {
        if (! self::supports($module, $tab)) {
            return;
        }

        $documents = in_array($module, ['ar', 'ap'], true);
        $documentPeriod = $documents ? $request->session()->get(self::DOCUMENT_SESSION_KEY) : null;
        $period = $documentPeriod ?? $request->session()->get(self::SESSION_KEY, ['pinned' => true]);
        // A bank link with explicit SAP evidence or dates has its own window.
        // Keep the pinned period for normal workspace navigation.
        if ($module === 'bank' && $request->anyFilled(['snapshot_id', 'cutoff', 'period_start', 'period_end'])) {
            $request->attributes->set('faros.workspace_period', ['pinned' => $period['pinned'] ?? true]);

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
}
