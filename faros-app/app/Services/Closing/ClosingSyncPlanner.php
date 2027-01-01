<?php

namespace App\Services\Closing;

use Carbon\CarbonImmutable as Date;
use DomainException;

class ClosingSyncPlanner
{
    public function months(string $start, string $end): array
    {
        foreach ([$start, $end] as $value) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (! $d || $d->format('Y-m-d') !== $value) {
                throw new DomainException('CLOSING_SYNC_DATE_INVALID');
            }
        }
        if ($start > $end || Date::parse($start)->diffInMonths(Date::parse($end)) > 1200) {
            throw new DomainException('CLOSING_SYNC_WINDOW_INVALID');
        }
        $windows = [];
        for ($d = Date::parse($start)->startOfMonth(); $d->toDateString() <= $end; $d = $d->addMonth()) {
            $windows[] = ['start' => max($d->toDateString(), $start), 'end' => min($d->endOfMonth()->toDateString(), $end)];
        }

        return array_reverse($windows);
    }

    public function arrivals(array $rows, int $cursor): array
    {
        $months = [];
        $last = $cursor;
        foreach ($rows as $row) {
            $id = $row['JdtNum'] ?? null;
            $date = substr($row['ReferenceDate'] ?? '', 0, 10);
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (! is_int($id) || $id <= $last || ! $parsed || $parsed->format('Y-m-d') !== $date || $date > now('Asia/Jakarta')->toDateString()) {
                throw new DomainException('CLOSING_SYNC_CURSOR_INVALID');
            }
            $last = $id;
            $months[substr($date, 0, 7)] = true;
        }

        return ['cursor' => $last, 'months' => array_keys($months)];
    }
}
