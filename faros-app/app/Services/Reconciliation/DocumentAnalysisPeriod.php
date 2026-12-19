<?php

namespace App\Services\Reconciliation;

use App\Models\ApAnalysisRun;
use App\Models\ArAnalysisRun;
use App\Models\SapSnapshot;
use DateTimeImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class DocumentAnalysisPeriod
{
    public const MARKER = 'DOCUMENT_ANALYSIS_PERIOD';

    private function __construct(public readonly string $from, public readonly string $to)
    {
        foreach ([$from, $to] as $value) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (! $date || $date->format('Y-m-d') !== $value) {
                throw new DomainException(self::MARKER);
            }
        }
        if ($from > $to) {
            throw new DomainException(self::MARKER);
        }
    }

    public static function rules(bool $required = false): array
    {
        return [
            'analysis_from' => [$required ? 'required' : 'required_with:analysis_to', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'analysis_to' => [$required ? 'required' : 'required_with:analysis_from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:analysis_from', 'before_or_equal:today'],
        ];
    }

    public static function fromInput(array $input): ?self
    {
        $from = $input['analysis_from'] ?? null;
        $to = $input['analysis_to'] ?? null;
        if ($from === null && $to === null) {
            return null;
        }
        if (! is_string($from) || ! is_string($to)) {
            throw new DomainException(self::MARKER);
        }

        return new self($from, $to);
    }

    public static function fromRun(ArAnalysisRun|ApAnalysisRun $run): ?self
    {
        return self::fromInput($run->payload['analysis_period'] ?? []);
    }

    public function query(): array
    {
        return ['analysis_from' => $this->from, 'analysis_to' => $this->to];
    }

    public function assertCoveredBy(SapSnapshot $snapshot, string $cutoff): void
    {
        if ($this->from < $snapshot->period_start || $this->to > $snapshot->period_end || $this->to > $cutoff) {
            throw new DomainException('DOCUMENT_ANALYSIS_PERIOD_COVERAGE');
        }
    }

    public function includes(string $date): bool
    {
        return $date >= $this->from && $date <= $this->to;
    }

    /** Preserve all applications while calculating capacity; limit what the matching run publishes. */
    public function matchingPayments(array $invoices, array $payments): array
    {
        $linked = [];
        foreach ($invoices as $invoice) {
            foreach ($invoice['applications'] as $application) {
                if ($application['kind'] === 'payment') {
                    $linked[$application['source_key']] = true;
                }
            }
            foreach ($invoice['recommendations'] as $candidate) {
                foreach ($candidate['source_keys'] as $key) {
                    $linked[$key] = true;
                }
            }
        }

        return array_filter($payments, fn ($payment) => $this->includes($payment['posting_date']) || isset($linked[$payment['source_key']]));
    }

    /** A partial workset cannot become the source for company-wide balances or forecasts. */
    public static function fullRuns($query, string $module)
    {
        return $query->whereNotExists(DB::table('audit_events')->selectRaw('1')
            ->whereColumn('entity_id', $module.'_analysis_runs.id')
            ->where('action', $module.'.analysis_queued')
            ->where('after_data->reason_code', self::MARKER));
    }
}
