<?php

namespace App\Support;

/** Explicit equivalence releases; all unrecognized source changes invalidate results. */
final class AnalysisCodeVersion
{
    // Only exact, parity-tested source trees may reuse a previous analysis version.
    // This release metadata is deliberately outside the source fingerprint input
    // (including its own digest in that input would create a circular hash).
    private const EQUIVALENT = [
        'ar' => [
            '73ee0b9049c6a0734bc4f9d8e47188d9e538a8fa767c67f697fafad6c96c2861' => '5b060ebfc74a20bbf62b7e5bd5768ab4b9c91f805904456088aed78f6b96cd6c',
        ],
        'ap' => [
            'f0064c4dfc06d46288d299cdb2220426415cc90e15412fe35518705e5b46b36f' => 'f1ca043fbd895520fb8f7e684896769afd15c3b7c3a8a663ac75099dc8fabb22',
        ],
    ];

    public static function resolve(string $module, string $fingerprint): string
    {
        return self::EQUIVALENT[$module][$fingerprint] ?? $fingerprint;
    }
}
