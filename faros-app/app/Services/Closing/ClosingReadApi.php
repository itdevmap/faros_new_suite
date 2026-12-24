<?php

namespace App\Services\Closing;

use App\Models\SapDataSource;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPolicy;
use App\Support\DecimalJson;
use DomainException;

class ClosingReadApi
{
    public function collection(SapClient $client, SapDataSource $source, string $path, array $initial = [], ?string $key = null): array
    {
        $rows = [];
        $seen = [];
        $query = $initial;
        $bytes = 0;
        for ($page = 0; $page < 500; $page++) {
            $body = $client->send($source, 'GET', $path, $query, 50)->body();
            $bytes += strlen($body);
            if ($bytes > 64 * 1024 * 1024) {
                throw new DomainException('CLOSING_COLLECTION_BYTE_LIMIT');
            }
            $d = DecimalJson::decode($body);
            if (! is_array($d['value'] ?? null)) {
                throw new DomainException('CLOSING_COLLECTION_INVALID');
            }
            foreach ($d['value'] as $row) {
                if (! is_array($row) || count($rows) >= 25000) {
                    throw new DomainException('CLOSING_COLLECTION_LIMIT');
                }
                if ($key !== null) {
                    $id = $row[$key] ?? null;
                    if (! is_scalar($id) || isset($seen[(string) $id])) {
                        throw new DomainException('CLOSING_COLLECTION_DUPLICATE');
                    }
                    $seen[(string) $id] = true;
                }
                $rows[] = $row;
            }
            $next = $d['@odata.nextLink'] ?? $d['odata.nextLink'] ?? null;
            if ($next === null) {
                return $rows;
            }
            if (! is_string($next) || ! $d['value']) {
                throw new DomainException('CLOSING_PAGINATION_INVALID');
            }
            $query = app(SapPolicy::class)->nextQuery($source->base_url, $path, $next, $initial, $query);
        }
        throw new DomainException('CLOSING_PAGE_LIMIT');
    }
}
