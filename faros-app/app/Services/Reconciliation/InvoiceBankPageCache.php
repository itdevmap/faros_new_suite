<?php

namespace App\Services\Reconciliation;

use Illuminate\Pagination\LengthAwarePaginator;

/** Encrypted bounded pages. A cache hit never decrypts, filters or sorts the full dataset. */
class InvoiceBankPageCache
{
    public function read(array $identity, array $filters): ?array
    {
        $page = (int) $filters['page'];
        $data = app(BankDisplayResultCache::class)->read($this->identity($identity, $filters, $page));
        if (! $data || ($data['page'] ?? null) !== $page || ! is_array($data['items'] ?? null)
            || count($data['items']) > (int) $filters['per_page'] || ! is_int($data['total'] ?? null)) {
            return null;
        }
        $items = $data['items'];
        $total = $data['total'];
        unset($data['items'], $data['total'], $data['page']);
        $data['rows'] = new LengthAwarePaginator($items, $total, (int) $filters['per_page'], $page,
            ['path' => route('workspace.show', ['module' => 'ar-ap-bank']), 'query' => array_diff_key($filters, ['page' => true])]);

        return $data;
    }

    public function put(array $identity, array $filters, array $rows, array $summary): void
    {
        $total = count($rows);
        $chunks = array_chunk($rows, (int) $filters['per_page']);
        foreach ($chunks ?: [[]] as $index => $items) {
            $page = $index + 1;
            $this->store($identity, $filters, $page, $items, $total, $summary);
        }
        if ((int) $filters['page'] > max(1, count($chunks))) {
            $this->store($identity, $filters, (int) $filters['page'], [], $total, $summary);
        }
    }

    private function store(array $identity, array $filters, int $page, array $items, int $total, array $summary): void
    {
        app(BankDisplayResultCache::class)->put($this->identity($identity, $filters, $page), $summary + compact('page', 'items', 'total'));
    }

    private function identity(array $identity, array $filters, int $page): array
    {
        unset($filters['page']);
        ksort($filters);

        return ['faros:invoice-bank:page:'.app(MatchingEvidence::class)->hash([$identity[0], $filters, $page]), $identity[1]];
    }
}
