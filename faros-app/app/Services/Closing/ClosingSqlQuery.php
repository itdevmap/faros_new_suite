<?php

namespace App\Services\Closing;

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapClient;
use App\Support\DecimalJson;
use DomainException;

/** Runs only a pre-existing, source-bound, reviewed SELECT definition; never creates SAP SQL. */
class ClosingSqlQuery
{
    public function assertSelect(string $sql, array $relations): void
    {
        if ($sql === '' || strlen($sql) > 65536 || preg_match('/;|--|\/\*|\*\//', $sql)) {
            throw new DomainException('CLOSING_QUERY_NOT_READ_ONLY');
        }
        $plain = preg_replace("/'(?:''|[^'])*'/s", "''", $sql);
        if (! preg_match('/^\s*(SELECT|WITH)\b/i', $plain) || preg_match('/\b(INSERT|UPDATE|DELETE|MERGE|UPSERT|CREATE|ALTER|DROP|TRUNCATE|CALL|EXEC|EXECUTE|GRANT|REVOKE|INTO)\b/i', $plain)) {
            throw new DomainException('CLOSING_QUERY_NOT_READ_ONLY');
        }
        // Require explicit JOINs so a comma cannot hide an unreviewed relation.
        preg_match_all('/\bFROM\b([\s\S]*?)(?=\b(?:WHERE|GROUP|ORDER|HAVING|UNION|LIMIT|OFFSET)\b|$)/i', $plain, $froms);
        foreach ($froms[1] as $from) {
            if (str_contains($from, ',')) {
                throw new DomainException('CLOSING_QUERY_RELATIONS_UNPROVEN');
            }
        }
        preg_match_all('/\b(?:FROM|JOIN)\s+("[A-Za-z0-9_@]+"|[A-Za-z0-9_@]+)(\s*\.)?/i', $plain, $matches, PREG_SET_ORDER);
        if (! $matches) {
            throw new DomainException('CLOSING_QUERY_RELATIONS_UNPROVEN');
        }
        foreach ($matches as $m) {
            if (! empty($m[2]) || ! in_array(trim($m[1], '"'), $relations, true)) {
                throw new DomainException('CLOSING_QUERY_RELATIONS_UNPROVEN');
            }
        }
    }

    public function run(User $actor, SapDataSource $source, array $contract, array $parameters): array
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        foreach (array_keys(ClosingAccess::TABS) as $tab) {
            app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], true);
        }
        app(ClosingSource::class)->validateProfile($contract, $source);
        $code = $contract['query_code'] ?? '';
        if (! is_string($code) || ! preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $code) || ! preg_match('/^[a-f0-9]{64}$/D', $contract['query_sha256'] ?? '')
            || ! is_array($contract['relations'] ?? null) || ! is_array($contract['parameters'] ?? null) || array_diff(array_keys($parameters), array_keys($contract['parameters'])) || array_diff(array_keys($contract['parameters']), array_keys($parameters))) {
            throw new DomainException('CLOSING_QUERY_CONTRACT_REQUIRED');
        }
        $pairs = [];
        foreach ($contract['parameters'] as $name => $type) {
            if (! preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $name)) {
                throw new DomainException('CLOSING_QUERY_PARAMETER_INVALID');
            }
            $value = $parameters[$name];
            if ($type === 'date') {
                $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
                if (! $date || $date->format('Y-m-d') !== $value) {
                    throw new DomainException('CLOSING_QUERY_PARAMETER_INVALID');
                }
                $value = "'".$value."'";
            } elseif ($type === 'integer' && is_int($value) && $value >= 0) {
                $value = (string) $value;
            } else {
                throw new DomainException('CLOSING_QUERY_PARAMETER_INVALID');
            }
            $pairs[] = $name.'='.$value;
        }
        $identity = $source->only(['company_id', 'version', 'environment', 'company_db', 'is_active']);
        $result = app(SapClient::class)->session($source, function ($client) use ($source, $code, $contract, $pairs) {
            $path = "SQLQueries('".$code."')";
            $definition = DecimalJson::decode($client->send($source, 'GET', $path)->body());
            if (($definition['SqlCode'] ?? null) !== $code || ! is_string($definition['SqlText'] ?? null)
                || ! hash_equals($contract['query_sha256'], hash('sha256', $definition['SqlText']))) {
                throw new DomainException('CLOSING_QUERY_DEFINITION_CHANGED');
            }
            $this->assertSelect($definition['SqlText'], $contract['relations']);

            return app(ClosingReadApi::class)->collection($client, $source, $path.'/List', $pairs ? ['ParamList' => implode('&', $pairs)] : []);
        });
        if ($source->fresh()->only(array_keys($identity)) !== $identity) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        foreach (array_keys(ClosingAccess::TABS) as $tab) {
            app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], true);
        }

        return ['source' => $source->only(['id', 'company_id', 'version', 'environment', 'company_db']), 'query_code' => $code, 'query_sha256' => $contract['query_sha256'],
            'parameters' => $parameters, 'authority_reference' => $contract['evidence_reference'], 'rows' => $result, 'at' => gmdate('c')];
    }
}
