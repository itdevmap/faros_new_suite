<?php

namespace App\Services\Reporting;

use App\Support\Decimal;
use Carbon\CarbonImmutable;

/** Combine approved statement days, including overlapping copies, on one continuous balance chain. */
final class BankStatementPeriodMovement
{
    private array $days = [];

    private bool $conflict = false;

    public function __construct(private readonly string $start, private readonly string $end) {}

    public function add(array $statement): void
    {
        $from = max($this->start, $statement['period_start']);
        $to = min($this->end, $statement['period_end']);
        $opening = Decimal::of($statement['opening_balance']);
        $movements = [];
        foreach ($statement['rows'] as $row) {
            $date = $row['date'];
            if ($date < $from) {
                $opening = Decimal::add($opening, Decimal::sub($row['credit'], $row['debit']));
            } elseif ($date <= $to) {
                $movements[$date] ??= ['in' => '0.0000', 'out' => '0.0000'];
                $movements[$date]['in'] = Decimal::add($movements[$date]['in'], $row['credit']);
                $movements[$date]['out'] = Decimal::add($movements[$date]['out'], $row['debit']);
            }
        }

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $values = ['opening' => $opening] + ($movements[$date] ?? ['in' => '0.0000', 'out' => '0.0000']);
            if (isset($this->days[$date]) && $this->days[$date] !== $values) {
                $this->conflict = true;
            }
            $this->days[$date] = $values;
            $opening = Decimal::add($opening, Decimal::sub($values['in'], $values['out']));
        }
    }

    public function summarize(string $closing): ?array
    {
        if ($this->conflict || ! isset($this->days[$this->start])) {
            return null;
        }
        $opening = $balance = $this->days[$this->start]['opening'];
        $in = $out = '0.0000';
        for ($day = CarbonImmutable::parse($this->start); $day->toDateString() <= $this->end; $day = $day->addDay()) {
            $row = $this->days[$day->toDateString()] ?? null;
            if ($row === null || Decimal::cmp($row['opening'], $balance) !== 0) {
                return null;
            }
            $in = Decimal::add($in, $row['in']);
            $out = Decimal::add($out, $row['out']);
            $balance = Decimal::add($balance, Decimal::sub($row['in'], $row['out']));
        }

        return Decimal::cmp($balance, $closing) === 0
            ? ['opening' => $opening, 'in' => $in, 'out' => $out, 'net' => Decimal::sub($in, $out)] : null;
    }
}
