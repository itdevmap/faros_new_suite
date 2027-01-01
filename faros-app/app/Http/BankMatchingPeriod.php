<?php

namespace App\Http;

use Illuminate\Http\Request;

class BankMatchingPeriod
{
    private const RETURN_CONTEXT = 'faros.bank_matching_return';

    public static function remember(Request $request, array $query): void
    {
        if ($request->boolean('issue_evidence') || $request->filled('gl_key')) {
            return;
        }

        $request->session()->put(self::RETURN_CONTEXT, ['scope' => self::scope($request), 'query' => $query]);
    }

    public static function previous(Request $request): array
    {
        $previous = $request->session()->get(self::RETURN_CONTEXT, []);

        return ($previous['scope'] ?? null) === self::scope($request) ? $previous['query'] : [];
    }

    private static function scope(Request $request): array
    {
        return [
            $request->user()?->id,
            config('faros.data_partition'),
            $request->attributes->get('faros.context')['revision'] ?? null,
            WorkspacePeriod::global($request),
            $request->session()->get(WorkspacePeriod::SESSION_KEY),
        ];
    }

    public static function filters(Request $request): array
    {
        $period = $request->validate([
            'period_start' => ['nullable', 'date_format:Y-m-d', \App\Support\BusinessDate::notAfterToday()],
            'period_end' => ['nullable', 'date_format:Y-m-d', \App\Support\BusinessDate::notAfterToday()],
        ]);

        if (isset($period['period_start'], $period['period_end'])) {
            $request->validate(
                ['period_end' => ['after_or_equal:period_start']],
                ['period_end.after_or_equal' => 'Tanggal Sampai harus sama dengan atau setelah tanggal Dari.'],
            );
        }

        return $period;
    }
}
