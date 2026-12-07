<?php

namespace App\Support;

use DomainException;

/** Preserve decimal/exponent JSON lexemes as strings without touching quoted string contents. */
class DecimalJson
{
    public static function decode(string $json): array
    {
        if (strlen($json) > 20 * 1024 * 1024) {
            throw new DomainException('SAP_RESPONSE_LIMIT');
        }
        self::checkMemoryBudget(strlen($json));
        $output = '';
        $length = strlen($json);
        for ($i = 0; $i < $length;) {
            $c = $json[$i];
            if ($c === '"') {
                $output .= $c;
                $i++;
                $escaped = false;
                while ($i < $length) {
                    $c = $json[$i++];
                    $output .= $c;
                    if ($escaped) {
                        $escaped = false;

                        continue;
                    }if ($c === '\\') {
                        $escaped = true;

                        continue;
                    }if ($c === '"') {
                        break;
                    }
                }
            } elseif ($c === '-' || ctype_digit($c)) {
                if (! preg_match('/\G-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?/', $json, $m, 0, $i)) {
                    throw new DomainException('SAP_RESPONSE_INVALID');
                }
                $lexeme = $m[0];
                $output .= strpbrk($lexeme, '.eE') !== false ? json_encode($lexeme, JSON_THROW_ON_ERROR) : $lexeme;
                $i += strlen($lexeme);
            } else {
                $output .= $c;
                $i++;
            }
        }
        try {
            $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new DomainException('SAP_RESPONSE_INVALID');
        }
        if (! is_array($result)) {
            throw new DomainException('SAP_RESPONSE_INVALID');
        }

        return $result;
    }

    public static function checkMemoryBudget(int $inputBytes): void
    {
        // JSON arrays/hash tables and the exact-decimal copy need more RAM than raw bytes.
        // Refuse before allocation instead of a fatal error bypassing the audited job handler.
        $limit = trim((string) ini_get('memory_limit'));
        $unit = strtolower(substr($limit, -1));
        $bytes = (int) $limit * match ($unit) {
            'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1
        };
        if ($bytes > 0 && memory_get_usage(true) + $inputBytes * 64 + 8 * 1024 * 1024 > $bytes) {
            throw new DomainException('SAP_MEMORY_BUDGET');
        }
    }
}
