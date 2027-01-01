<?php

namespace App\Services\Sap;

use DomainException;

class SapPolicy
{
    public const LOCAL_CURRENCY_ACTION = 'SBOBobService_GetLocalCurrency';

    public function environments(): array
    {
        $partition = config('faros.data_partition');

        return $partition === 'Production' && config('sap.production_enabled') !== true ? [] : [$partition];
    }

    public function environmentEnabled(string $environment): bool
    {
        return in_array($environment, $this->environments(), true);
    }

    public function allowsUnverifiedTls(string $environment): bool
    {
        return $this->environmentEnabled($environment)
            && ($environment === 'Testing' || config('sap.production_tls_opt_out_enabled') === true);
    }

    public function assertEnvironment(string $environment): void
    {
        if (! in_array($environment, ['Testing', 'Production'], true)) {
            throw new DomainException('SAP_ENVIRONMENT_INVALID');
        }
        if ($environment !== config('faros.data_partition')) {
            throw new DomainException('SAP_SOURCE_OUTSIDE_RUNTIME');
        }
        if (! $this->environmentEnabled($environment)) {
            throw new DomainException('SAP_PRODUCTION_NOT_ENABLED');
        }
    }

    public function address(string $base): array
    {
        $u = parse_url($base);
        if (! $u || strlen($base) > 255 || preg_match('~[\\\\\x00-\x20]~', $base) || ($u['scheme'] ?? '') !== 'https' || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment']) || ! preg_match('~^/b1s/v[12]$~D', $u['path'] ?? '')) {
            throw new DomainException('SAP_ENDPOINT_INVALID');
        }
        $host = strtolower($u['host'] ?? '');
        $port = $u['port'] ?? 443;
        $literal = trim($host, '[]');
        if ($port < 1 || $port > 65535 || $host === '') {
            throw new DomainException('SAP_ENDPOINT_INVALID');
        }
        if (filter_var($literal, FILTER_VALIDATE_IP)) {
            $this->assertAddress($literal);
        } elseif (! preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\.?$/D', $host) || preg_match('/^[0-9.]+$|^(?:0x[0-9a-f]+\.?)+$/iD', $host)) {
            throw new DomainException('SAP_ENDPOINT_INVALID');
        } elseif (rtrim($host, '.') === 'localhost' || str_ends_with(rtrim($host, '.'), '.localhost')) {
            throw new DomainException('SAP_ENDPOINT_UNSAFE');
        }

        return ['host' => $host, 'port' => $port];
    }

    public function endpoint(string $base): array
    {
        $endpoint = $this->address($base);
        $literal = trim($endpoint['host'], '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP)) {
            return $endpoint + ['ips' => [$literal]];
        }
        // Optional existing DNS overrides remain useful, but are not a registration gate.
        $overrides = config('sap.endpoints', []);
        if (! is_array($overrides)) {
            throw new DomainException('SAP_ENDPOINT_UNSAFE');
        }
        $ips = $overrides[$endpoint['host'].':'.$endpoint['port']] ?? app(SapHostResolver::class)->addresses($endpoint['host']);
        if (! is_array($ips) || ! $ips || count($ips) > 32) {
            throw new DomainException('SAP_HOST_UNRESOLVED');
        }
        foreach ($ips as $ip) {
            $this->assertAddress($ip);
        }

        return $endpoint + ['ips' => array_values(array_unique($ips))];
    }

    private function assertAddress(mixed $ip): void
    {
        if (! is_string($ip) || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new DomainException('SAP_ENDPOINT_UNSAFE');
        }
        $binary = inet_pton($ip);
        $first = ord($binary[0]);
        if (strlen($binary) === 4) {
            $unsafe = $first === 0 || $first === 127 || $first >= 224 || $first === 169 && ord($binary[1]) === 254;
        } else {
            // Permit global/ULA unicast; reject local, metadata and transition encodings.
            $unicast = ($first & 0xE0) === 0x20 || ($first & 0xFE) === 0xFC;
            $unsafe = ! $unicast || substr($binary, 0, 2) === "\x20\x02" || substr($binary, 0, 4) === "\x20\x01\x00\x00";
        }
        if ($unsafe) {
            throw new DomainException('SAP_ENDPOINT_UNSAFE');
        }
    }

    public function request(string $method, string $resource): void
    {
        $ok = $method === 'POST' && in_array($resource, ['Login', 'Logout', self::LOCAL_CURRENCY_ACTION, 'CompanyService_GetAdminInfo', 'CompanyService_GetCompanyInfo'], true)
            || $method === 'GET' && (in_array($resource, ['', '$metadata', 'BusinessPartners', 'UserFieldsMD', 'CashFlowLineItems', 'CompanyService_GetAdminInfo', 'CompanyService_GetCompanyInfo', 'FinancialReportTemplates', 'SQLQueries', 'JournalEntryDocumentTypes', 'U_GROUP_CASHFLOW'], true)
                || ($resource !== 'InternalReconciliations' && array_key_exists($resource, config('sap.objects')))
                || preg_match("/^SQLQueries\('[A-Za-z0-9_.-]{1,64}'\)(?:\/List)?$/D", $resource)
                || preg_match('/^InternalReconciliations\([1-9][0-9]{0,9}\)$/D', $resource));
        if (! $ok) {
            throw new DomainException('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN');
        }
    }

    public function nextQuery(string $base, string $object, string $next, array $initial, array $current): array
    {
        if (strlen($next) > 4096 || preg_match('~[\\\\\x00-\x20]~', $next)) {
            throw new DomainException('SAP_PAGINATION_INVALID');
        }
        $u = parse_url($next);
        $b = parse_url($base);
        if (! $u || isset($u['user']) || isset($u['fragment']) || isset($u['host']) && (($u['scheme'] ?? '') !== 'https' || strtolower($u['host']) !== strtolower($b['host']) || ($u['port'] ?? 443) !== ($b['port'] ?? 443))) {
            throw new DomainException('SAP_PAGINATION_ORIGIN');
        }
        if (! in_array($u['path'] ?? '', [$object, $b['path'].'/'.$object], true)) {
            throw new DomainException('SAP_PAGINATION_PATH');
        }
        parse_str($u['query'] ?? '', $q);
        if (array_diff(array_keys($q), array_merge(array_keys($initial), ['$skip', '$skiptoken'])) || ! isset($q['$skip']) && ! isset($q['$skiptoken'])) {
            throw new DomainException('SAP_PAGINATION_QUERY');
        }
        foreach ($initial as $key => $value) {
            if (isset($q[$key]) && $q[$key] !== (string) $value) {
                throw new DomainException('SAP_PAGINATION_WINDOW_CHANGED');
            }
        }
        if (isset($q['$skip']) && (! ctype_digit((string) $q['$skip']) || (int) $q['$skip'] <= (int) ($current['$skip'] ?? -1))) {
            throw new DomainException('SAP_PAGINATION_NOT_ADVANCING');
        }

        return array_merge($initial, $q);
    }
}
