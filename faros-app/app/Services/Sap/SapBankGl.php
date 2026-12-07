<?php

namespace App\Services\Sap;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Support\DecimalJson;
use DomainException;
use Illuminate\Support\Facades\DB;

class SapBankGl
{
    private const FIELDS = 'Code,Name,FormatCode,ActiveAccount,CashAccount,FrozenFor,AcctCurrency';

    public function source(User $actor, int $company, string $environment, int $id): SapDataSource
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'admin.companies');
        $access->authorize($actor, 'sap.connection.manage');
        $source = SapDataSource::whereKey($id)->where('company_id', $company)->where('environment', $environment)->first();
        if (! $source || ! $source->is_active || ! Company::whereKey($company)->where('is_active', true)->exists()) {
            throw new DomainException('INTAKE_GL_SOURCE_INVALID');
        }

        return $source;
    }

    public function catalog(User $actor, int $company, string $environment, int $id, string $currency): array
    {
        $source = $this->source($actor, $company, $environment, $id);
        try {
            $rows = $this->read($source, $currency);
            $this->assertCurrent($actor, $source);
            app(AuditTrailService::class)->append('intake', 'gl_catalog.loaded', 'sap_data_source', $id, $actor->id, $company, after: ['source_id' => $id, 'version' => $source->version, 'counts' => ['accounts' => count($rows)]]);

            return ['source_id' => $id, 'source_version' => $source->version, 'accounts' => $rows];
        } catch (DomainException $error) {
            app(AuditTrailService::class)->append('intake', 'gl_catalog.failed', 'sap_data_source', $id, $actor->id, $company, after: ['reason_code' => $error->getMessage()]);
            throw $error;
        }
    }

    public function verify(User $actor, int $company, string $environment, int $id, string $currency, string $code): SapDataSource
    {
        $source = $this->source($actor, $company, $environment, $id);
        if (! preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $code)) {
            throw new DomainException('INTAKE_GL_INVALID');
        }
        $rows = $this->read($source, $currency, $code);
        if (count($rows) !== 1 || $rows[0]['code'] !== $code) {
            throw new DomainException('INTAKE_GL_INVALID');
        }

        return $source;
    }

    public function assertCurrent(User $actor, SapDataSource $expected): void
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'admin.companies');
        $access->authorize($actor, 'sap.connection.manage');
        $locking = DB::transactionLevel() > 0;
        $company = Company::whereKey($expected->company_id)->when($locking, fn ($q) => $q->lockForUpdate())->first();
        $current = SapDataSource::whereKey($expected->id)->when($locking, fn ($q) => $q->lockForUpdate())->first();
        if (! $current || ! $current->is_active || $current->version !== $expected->version || $current->company_id !== $expected->company_id || $current->environment !== $expected->environment || ! $company?->is_active) {
            throw new DomainException('SAP_SOURCE_CHANGED');
        }
    }

    private function read(SapDataSource $source, string $currency, ?string $code = null): array
    {
        if (! preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new DomainException('INTAKE_GL_INVALID');
        }

        return app(SapClient::class)->session($source, function (SapClient $client) use ($source, $currency, $code) {
            $filter = "ActiveAccount eq 'tYES' and CashAccount eq 'tYES' and FrozenFor eq 'tNO'";
            if ($code !== null) {
                $filter .= " and Code eq '".$code."'";
            }
            $initial = ['$select' => self::FIELDS, '$filter' => $filter, '$orderby' => 'Code asc'];
            $query = $initial;
            $result = $seen = [];
            for ($page = 0; $page < config('sap.max_pages'); $page++) {
                $data = DecimalJson::decode($client->send($source, 'GET', 'ChartOfAccounts', $query)->body());
                if (! isset($data['value']) || ! is_array($data['value']) || ! array_is_list($data['value'])) {
                    throw new DomainException('SAP_RESPONSE_INVALID');
                }
                foreach ($data['value'] as $row) {
                    if (! is_array($row) || ! is_string($row['Code'] ?? null) || ! preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $row['Code']) || ! is_string($row['Name'] ?? null) || trim($row['Name']) === '' || ! is_string($row['AcctCurrency'] ?? null)) {
                        throw new DomainException('SAP_RESPONSE_INVALID');
                    }
                    if (isset($seen[$row['Code']]) || count($seen) >= config('sap.max_records')) {
                        throw new DomainException('SAP_DUPLICATE_OR_INVALID_KEY');
                    }
                    $seen[$row['Code']] = true;
                    if (($row['ActiveAccount'] ?? null) !== 'tYES' || ($row['CashAccount'] ?? null) !== 'tYES' || ($row['FrozenFor'] ?? null) !== 'tNO' || ! in_array($row['AcctCurrency'], [$currency, '##'], true)) {
                        continue;
                    }
                    $result[] = ['code' => $row['Code'], 'display_code' => is_string($row['FormatCode'] ?? null) && $row['FormatCode'] !== '' ? $row['FormatCode'] : $row['Code'], 'name' => mb_substr($row['Name'], 0, 255), 'currency' => $row['AcctCurrency']];
                }
                $next = $data['@odata.nextLink'] ?? $data['odata.nextLink'] ?? null;
                if ($next === null) {
                    return $result;
                }
                if (! is_string($next)) {
                    throw new DomainException('SAP_PAGINATION_INVALID');
                }
                $nextQuery = app(SapPolicy::class)->nextQuery($source->base_url, 'ChartOfAccounts', $next, $initial, $query);
                if ($nextQuery === $query) {
                    throw new DomainException('SAP_PAGINATION_NOT_ADVANCING');
                }
                $query = $nextQuery;
            }
            throw new DomainException('SAP_PAGE_LIMIT');
        });
    }
}
