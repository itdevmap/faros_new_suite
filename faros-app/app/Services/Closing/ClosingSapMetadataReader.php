<?php

namespace App\Services\Closing;

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPolicy;
use App\Support\DecimalJson;
use DomainException;

class ClosingSapMetadataReader
{
    public function read(User $actor, SapDataSource $source): array
    {
        $this->authorize($actor, $source);
        $identity = $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']);
        $out = app(SapClient::class)->session($source, function (SapClient $client) use ($source) {
            $out = [];
            foreach (['UserFieldsMD' => ['$filter' => "TableName eq 'OACT' or TableName eq 'AACT'", '$orderby' => 'TableName,FieldID'],
                'CashFlowLineItems' => ['$orderby' => 'LineItemID']] as $object => $query) {
                try {
                    $out[$object] = ['status' => 'READ', 'rows' => $this->collection($client, $source, $object, $query)];
                } catch (DomainException $e) {
                    $out[$object] = ['status' => 'DATA NOT AVAILABLE', 'reason' => $e->getMessage(), 'rows' => []];
                }
            }

            return $out;
        });
        if ($source->fresh()->only(array_keys($identity)) !== $identity) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        $this->authorize($actor, $source);

        return $out;
    }

    private function authorize(User $actor, SapDataSource $source): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        foreach (array_keys(ClosingAccess::TABS) as $tab) {
            app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id]);
        }
    }

    private function collection(SapClient $client, SapDataSource $source, string $object, array $initial): array
    {
        $query = $initial;
        $rows = [];
        $seen = [];
        for ($page = 0; $page < 200; $page++) {
            $data = DecimalJson::decode($client->send($source, 'GET', $object, $query, 50)->body());
            if (! is_array($data['value'] ?? null)) {
                throw new DomainException('CLOSING_METADATA_COLLECTION_INVALID');
            }
            foreach ($data['value'] as $row) {
                if (! is_array($row)) {
                    throw new DomainException('CLOSING_METADATA_COLLECTION_INVALID');
                }
                $key = $object === 'UserFieldsMD' ? ($row['TableName'] ?? '').':'.($row['FieldID'] ?? '') : (string) ($row['LineItemID'] ?? '');
                $id = $row[$object === 'UserFieldsMD' ? 'FieldID' : 'LineItemID'] ?? null;
                if ($key === '' || $key === ':' || isset($seen[$key]) || count($rows) >= 10000
                    || ! is_int($id) && ! is_string($id) || ! preg_match('/^\d{1,10}$/D', (string) $id)
                    || $object === 'UserFieldsMD' && ! in_array($row['TableName'] ?? '', ['OACT', 'AACT'], true)) {
                    throw new DomainException('CLOSING_METADATA_COLLECTION_INVALID');
                }
                $seen[$key] = true;
                $allowed = $object === 'UserFieldsMD'
                    ? ['TableName', 'FieldID', 'Name', 'Description', 'Type', 'SubType', 'DefaultValue', 'Mandatory', 'ValidValuesMD', 'LinkedTable', 'LinkedUDO']
                    : ['LineItemID', 'LineItemName', 'ActiveLineItem', 'ParentArticle', 'Level', 'Drawer'];
                $rows[] = array_intersect_key($row, array_flip($allowed));
            }
            $next = $data['odata.nextLink'] ?? $data['@odata.nextLink'] ?? null;
            if ($next === null) {
                return $rows;
            }
            if (! is_string($next) || ! $data['value']) {
                throw new DomainException('CLOSING_METADATA_PAGINATION_INVALID');
            }
            $query = app(SapPolicy::class)->nextQuery($source->base_url, $object, $next, $initial, $query);
        }
        throw new DomainException('CLOSING_METADATA_PAGE_LIMIT');
    }
}
