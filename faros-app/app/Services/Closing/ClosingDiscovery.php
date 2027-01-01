<?php

namespace App\Services\Closing;

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapClient;
use App\Support\DecimalJson;
use DomainException;

class ClosingDiscovery
{
    public function read(User $actor, SapDataSource $source): array
    {
        $this->authorize($actor, $source);
        $identity = $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']);
        $master = app(ClosingCashFlowMaster::class);
        $groups = $master->stored($source)['groups'] ?? $master->groupsFromFacts(app(ClosingFactStore::class)->current($source)?->facts ?? []);
        $out = app(SapClient::class)->session($source, function (SapClient $client) use ($source, $groups) {
            $xml = $client->send($source, 'GET', '$metadata')->body();
            $parsed = app(ClosingMetadataAudit::class)->parse($xml);
            $previous = libxml_use_internal_errors(true);
            try {
                $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $operations = [];
            foreach ($doc->xpath('//*[local-name()="FunctionImport"]') as $op) {
                $attrs = $op->attributes('http://schemas.microsoft.com/ado/2007/08/dataservices/metadata');
                $operations[(string) $op['Name']] = ['method' => (string) ($attrs['HttpMethod'] ?? ''), 'return_type' => (string) $op['ReturnType']];
            }
            $allSets = [];
            foreach ($doc->xpath('//*[local-name()="EntitySet"]') as $set) {
                $allSets[(string) $set['Name']] = (string) $set['EntityType'];
            }
            $out = ['metadata_xml' => $xml, 'sap_version' => $client->serverVersion(), 'schema' => $parsed, 'entity_sets' => $allSets,
                'read_operations' => array_filter($operations, fn ($v, $k) => preg_match('/CompanyService_Get|FinancialReport|CashFlow/i', $k), ARRAY_FILTER_USE_BOTH), 'reads' => []];
            $paths = ['', 'CompanyService_GetCompanyInfo', 'CompanyService_GetAdminInfo', 'FinancialReportTemplates', 'SQLQueries'];
            if ($groups !== []) {
                $out['reads']['U_GROUP_CASHFLOW'] = ['status' => 'SOURCE DATA VERIFIED', 'method' => 'STORED', 'body' => ['value' => $groups]];
            }
            foreach (['JournalEntryDocumentTypes', 'U_GROUP_CASHFLOW'] as $candidate) {
                if (isset($allSets[$candidate]) && ! isset($out['reads'][$candidate])) {
                    $paths[] = $candidate;
                }
            }
            foreach ($paths as $path) {
                try {
                    $method = 'GET';
                    if (str_starts_with($path, 'CompanyService_') && ($operations[$path]['method'] ?? null) === 'POST') {
                        $method = 'POST';
                    }
                    $collectionKeys = ['FinancialReportTemplates' => 'InternalNumber', 'SQLQueries' => 'SqlCode', 'JournalEntryDocumentTypes' => null, 'U_GROUP_CASHFLOW' => 'Code'];
                    $body = array_key_exists($path, $collectionKeys)
                        ? ['value' => app(ClosingReadApi::class)->collection($client, $source, $path, [], $collectionKeys[$path])]
                        : DecimalJson::decode($client->send($source, $method, $path)->body());
                    $out['reads'][$path ?: '(service document)'] = ['status' => 'SOURCE DATA VERIFIED', 'method' => $method, 'body' => $body];
                } catch (DomainException $e) {
                    $out['reads'][$path ?: '(service document)'] = ['status' => 'VALIDATION BLOCKED', 'reason' => $e->getMessage()];
                }
            }
            foreach (['first_journal_date' => fn () => $client->firstJournalDate($source), 'last_journal_date' => fn () => $client->lastJournalDate($source)] as $field => $read) {
                try {
                    $out[$field] = $read();
                } catch (DomainException $e) {
                    $out[$field] = null;
                    $out[$field.'_error'] = $e->getMessage();
                }
            }
            $out['udf_and_cash_items'] = null;
            $head = DecimalJson::decode($client->send($source, 'GET', 'JournalEntries', ['$select' => 'JdtNum', '$orderby' => 'JdtNum desc', '$top' => 1])->body());
            if (! is_array($head['value'] ?? null) || count($head['value']) > 1 || ($head['value'] && ! is_int($head['value'][0]['JdtNum'] ?? null))) {
                throw new DomainException('CLOSING_SYNC_CURSOR_INVALID');
            }
            $out['journal_id_watermark'] = $head['value'][0]['JdtNum'] ?? 0;
            foreach (['UserFieldsMD' => ["TableName eq 'OACT' or TableName eq 'AACT'", null], 'CashFlowLineItems' => [null, 'LineItemID']] as $path => [$filter, $key]) {
                try {
                    $out['udf_and_cash_items'][$path] = app(ClosingReadApi::class)->collection($client, $source, $path, $filter ? ['$filter' => $filter] : [], $key);
                } catch (DomainException $e) {
                    $out['udf_and_cash_items'][$path] = ['error' => $e->getMessage()];
                }
            }

            return $out;
        });
        if ($source->fresh()->only(array_keys($identity)) !== $identity) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        $this->authorize($actor, $source);

        return ['source' => $identity, 'at' => gmdate('c')] + $out;
    }

    private function authorize(User $actor, SapDataSource $source): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        app(ClosingAccess::class)->authorize($actor, 'coa-trend', [$source->company_id], true);
    }
}
