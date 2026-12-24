<?php

namespace App\Support;

/** Request-local display reads; never starts background preparation or analysis. */
final class InlineDisplayRead
{
    private const ATTRIBUTE = 'faros.inline_display_read';

    public static function cacheOnly(): bool
    {
        return request()->attributes->get('faros.display_cache_only') === true;
    }

    public static function cached(callable $read): mixed
    {
        $attributes = request()->attributes;
        $previous = $attributes->get('faros.display_cache_only');
        $attributes->set('faros.display_cache_only', true);
        try {
            return $read();
        } finally {
            if ($previous === null) {
                $attributes->remove('faros.display_cache_only');
            } else {
                $attributes->set('faros.display_cache_only', $previous);
            }
        }
    }

    public static function active(): bool
    {
        return request()->attributes->get(self::ATTRIBUTE) === true;
    }

    /** Let a heavy display component use its existing background preparation. */
    public static function defer(callable $read): mixed
    {
        $attributes = request()->attributes;
        $present = $attributes->has(self::ATTRIBUTE);
        $previous = $attributes->get(self::ATTRIBUTE);
        $attributes->set(self::ATTRIBUTE, false);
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
