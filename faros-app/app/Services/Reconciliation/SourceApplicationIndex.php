<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal;

/** Invocation-local lookup of recorded applications; does not infer settlement. */
final class SourceApplicationIndex
{
    private array $sources = [];

    private array $reconciliations = [];

    private array $summaries = [];

    private array $indexed = [];

    public function __construct(private readonly array $invoices) {}

    /** Sum only a requested bucket, in original application order. */
    public function summary(string $invoice, ?string $kind, string $source, bool $reconciliation = false): array
    {
        if ($kind === null) {
            return ['verified' => false, 'amount' => null];
        }
        if (! isset($this->indexed[$invoice])) {
            $this->index($invoice);
        }
        $type = $reconciliation ? 'ir' : $kind;
        if (isset($this->summaries[$invoice][$type][$source])) {
            return $this->summaries[$invoice][$type][$source];
        }
        $bucket = $reconciliation
            ? ($this->reconciliations[$invoice][$source] ?? [])
            : ($this->sources[$invoice][$kind][$source] ?? []);

        return $this->summaries[$invoice][$type][$source] = [
            'verified' => $bucket !== [],
            'amount' => $bucket !== [] ? Decimal::sum($bucket['amounts']) : null,
        ];
    }

    private function index(string $invoice): void
    {
        foreach ($this->invoices[$invoice]['applications'] as $application) {
            $kind = $application['kind'];
            // Computed applications carry an amount, including exact zero.
            // Preserve array_column's omission of a missing amount as well.
            $amount = array_key_exists('amount', $application) ? [$application['amount']] : [];
            if ($kind === 'manual_ir') {
                $key = (string) $application['key'];
                if (str_starts_with($key, 'ir:')) {
                    // Every complete prefix preserves the original starts_with
                    // check, including recon identities containing a colon.
                    $offset = 3;
                    while (($colon = strpos($key, ':', $offset)) !== false) {
                        $source = substr($key, 3, $colon - 3);
                        $this->append($this->reconciliations[$invoice][$source], $amount);
                        $offset = $colon + 1;
                    }
                }
            } elseif (in_array($kind, ['payment', 'credit', 'down_payment'], true) && is_string($application['source_key'] ?? null)) {
                // The previous predicate used === against a string source key.
                $this->append($this->sources[$invoice][$kind][$application['source_key']], $amount);
            }
        }
        $this->indexed[$invoice] = true;
    }

    private function append(?array &$bucket, array $amount): void
    {
        // An application missing its amount still establishes bucket presence.
        $bucket ??= ['amounts' => []];
        foreach ($amount as $value) {
            $bucket['amounts'][] = $value;
        }
    }
}
