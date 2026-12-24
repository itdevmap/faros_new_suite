<?php

namespace App\Support;

/** Request-local display reads; never starts background preparation or analysis. */
final class InlineDisplayRead
{
    private const ATTRIBUTE = 'faros.inline_display_read';

    public static function active(): bool
    {
        return request()->attributes->get(self::ATTRIBUTE) === true;
    }

    public static function run(callable $read): mixed
    {
        $attributes = request()->attributes;
        $present = $attributes->has(self::ATTRIBUTE);
        $previous = $attributes->get(self::ATTRIBUTE);
        $attributes->set(self::ATTRIBUTE, true);

        try {
            return $read();
        } finally {
            if ($present) {
                $attributes->set(self::ATTRIBUTE, $previous);
            } else {
                $attributes->remove(self::ATTRIBUTE);
            }
        }
    }
}
