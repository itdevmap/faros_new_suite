<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Calendar dates follow the WIB filters; storage timestamps keep their existing timezone. */
final class BusinessDate
{
    public static function notAfterToday(): string
    {
        return 'before_or_equal:'.CarbonImmutable::now('Asia/Jakarta')->toDateString();
    }
}
