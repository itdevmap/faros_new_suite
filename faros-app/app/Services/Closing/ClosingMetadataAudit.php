<?php

namespace App\Services\Closing;

use App\Services\Sap\SapPolicy;
use DomainException;

/** Schema discovery only. An advertised entity is not proof of authorized data access. */
class ClosingMetadataAudit
{
    public function parse(#[\SensitiveParameter] string $xml): array
    {
        if (strlen($xml) > 20 * 1024 * 1024 || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new DomainException('CLOSING_METADATA_UNSAFE');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
            if ($doc === false) {
                throw new DomainException('CLOSING_METADATA_INVALID');
            }
            $types = [];
            foreach ($doc->xpath('//*[local-name()="EntityType" or local-name()="ComplexType"]') as $type) {
                $name = (string) $type->xpath('..')[0]['Namespace'].'.'.(string) $type['Name'];
                $properties = [];
                foreach ($type->xpath('./*[local-name()="Property"]') as $p) {
                    $properties[(string) $p['Name']] = ['type' => (string) $p['Type'],
                        'default' => isset($p['DefaultValue']) ? (string) $p['DefaultValue'] : null,
                        'nullable' => isset($p['Nullable']) ? (string) $p['Nullable'] : null];
                }
                $types[$name] = ['base' => (string) $type['BaseType'], 'properties' => $properties];
            }
            $resolve = function (string $name, array $seen = []) use (&$resolve, $types): array {
                if (! isset($types[$name]) || isset($seen[$name]) || count($seen) > 12) {
                    throw new DomainException('CLOSING_METADATA_TYPE_INVALID');
                }
                $seen[$name] = true;
                $t = $types[$name];

                return array_replace($t['base'] === '' ? [] : $resolve($t['base'], $seen), $t['properties']);
            };
            $entities = [];
            foreach ($doc->xpath('//*[local-name()="EntitySet"]') as $set) {
                $name = (string) $set['Name'];
                if (! preg_match('/ChartOfAccount|JournalEntr|CashFlow|FinancialReport|UserFields|SQLQueries|History.*Account|IncomingPayments|VendorPayments|U_GROUP_CASHFLOW/i', $name)) {
                    continue;
                }
                $properties = $resolve((string) $set['EntityType']);
                $children = [];
                foreach ($properties as $field => $p) {
                    if (preg_match('/^Collection\(([^)]+)\)$/D', $p['type'], $m) && isset($types[$m[1]])) {
                        $children[$field] = $resolve($m[1]);
                    }
                }
                try {
                    app(SapPolicy::class)->request('GET', $name);
                    $allowed = true;
                } catch (DomainException) {
                    $allowed = false;
                }
                $entities[$name] = ['existing_policy_get' => $allowed, 'properties' => $properties, 'collections' => $children];
            }
            $operations = [];
            foreach ($doc->xpath('//*[local-name()="FunctionImport" or local-name()="Action" or local-name()="Function"]') as $op) {
                $name = (string) $op['Name'];
                if (preg_match('/CashFlow|FinancialReport|UserFields|ChartOfAccount|AdminInfo/i', $name)) {
                    $operations[] = $name;
                }
            }
            ksort($entities);
            sort($operations);
            $assignmentTypes = [];
            foreach ($types as $name => $type) {
                if (preg_match('/\.CashFlowAssignment$/D', $name)) {
                    $assignmentTypes[$name] = $resolve($name);
                }
            }
            $journalTypes = [];
            foreach ($doc->xpath('//*[local-name()="EnumType" and @Name="TransTypesEnum"]/*[local-name()="Member"]') as $member) {
                $journalTypes[(string) $member['Name']] = (string) $member['Value'];
            }
            $reportEntities = [];
            foreach ($doc->xpath('//*[local-name()="EntitySet"]') as $set) {
                if (preg_match('/Report|Financial|History|Archive|AACT/i', (string) $set['Name'])) {
                    $reportEntities[] = (string) $set['Name'];
                }
            }

            return ['entities' => $entities, 'advertised_operations_not_called' => array_values(array_unique($operations)),
                'cash_assignment_types' => $assignmentTypes, 'journal_type_enum' => $journalTypes, 'report_history_entities_advertised_not_queried' => $reportEntities,
                'semantic_limit' => 'Schema types/default attributes do not establish CUFD descriptions, UFD1 valid values, configured templates, transaction assignments or business meaning.'];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
