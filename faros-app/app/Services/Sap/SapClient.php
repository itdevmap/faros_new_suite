<?php

namespace App\Services\Sap;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Support\DecimalJson;
use DomainException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class SapClient
{
    private array $cookies = [];

    private ?float $lookupDeadline = null;

    private ?string $serverVersion = null;

    public function serverVersion(): ?string
    {
        return $this->serverVersion;
    }

    private function authenticate(SapDataSource $source): void
    {
        $login = $this->send($source, 'POST', 'Login', ['CompanyDB' => $source->company_db, 'UserName' => $source->credentials['username'], 'Password' => $source->credentials['password']]);
        $id = $login->json('SessionId');
        if (! is_string($id) || ! preg_match('/^[a-zA-Z0-9-]{8,200}$/D', $id)) {
            throw new DomainException('SAP_LOGIN_SESSION_INVALID');
        }
        $version = $login->json('Version');
        $this->serverVersion = (is_string($version) || is_int($version)) && preg_match('/^[0-9.]{1,40}$/D', (string) $version) ? (string) $version : null;
        $this->cookies = ['B1SESSION' => $id];
        foreach ($login->cookies()->toArray() as $cookie) {
            if ($cookie['Name'] === 'ROUTEID' && preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $cookie['Value'])) {
                $this->cookies['ROUTEID'] = $cookie['Value'];
            }
        }
    }

    public function localCurrency(SapDataSource $source): string
    {
        $response = $this->send($source, 'POST', SapPolicy::LOCAL_CURRENCY_ACTION);
        $currency = $response->json('value') ?? trim($response->body());
        if (! is_string($currency) || ! preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new DomainException('SAP_LOCAL_CURRENCY_UNAVAILABLE');
        }

        return $currency;
    }

    public function lastJournalDate(SapDataSource $source): ?string
    {
        $d = $this->decode($this->send($source, 'GET', 'JournalEntries', ['$select'=>'JdtNum,ReferenceDate', '$orderby'=>'ReferenceDate desc,JdtNum desc', '$top'=>1]));
        if (!isset($d['value']) || !is_array($d['value']) || count($d['value'])>1) { throw new DomainException('SAP_FIRST_JOURNAL_INVALID'); }
        if (!$d['value']) { return null; }
        $date=substr($d['value'][0]['ReferenceDate']??'',0,10);$parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if (!$parsed || $parsed->format('Y-m-d')!==$date || !isset($d['value'][0]['JdtNum'])) { throw new DomainException('SAP_FIRST_JOURNAL_INVALID'); }
        return $date;
    }

    public function bankAccountBalance(SapDataSource $source, string $code): ?array
    {
        if ($code==='' || strlen($code)>128 || preg_match('/[\x00-\x1f]/',$code)) { throw new DomainException('SAP_BANK_GL_MAPPING_REQUIRED'); }
        $d=$this->decode($this->send($source,'GET','ChartOfAccounts',[
            '$filter'=>"Code eq '".str_replace("'","''",$code)."'", '$select'=>'Code,AcctCurrency,Balance', '$top'=>2,
        ]));
        if (!isset($d['value']) || !is_array($d['value']) || count($d['value'])!==1 || ($d['value'][0]['Code']??null)!==$code) { throw new DomainException('SAP_BANK_GL_MAPPING_REQUIRED'); }
        return array_key_exists('Balance',$d['value'][0])?$d['value'][0]:null;
    }

    public function businessPartner(SapDataSource $source, #[\SensitiveParameter] string $code): ?array
    {
        $data = $this->decode($this->send($source, 'GET', 'BusinessPartners', [
            '$select' => 'CardCode,CardName,CardType',
            '$filter' => "CardCode eq '".str_replace("'", "''", $code)."'",
            '$top' => 2,
        ]));
        if (! isset($data['value']) || ! is_array($data['value']) || ! array_is_list($data['value'])
            || count($data['value']) > 1 || isset($data['@odata.nextLink']) || isset($data['odata.nextLink'])) {
            throw new DomainException('SAP_RESPONSE_INVALID');
        }
        if (! $data['value']) {
            return null;
        }
        $row = $data['value'][0];
        if (! is_array($row) || ($row['CardCode'] ?? null) !== $code || ! is_string($row['CardName'] ?? null)) {
            throw new DomainException('SAP_RESPONSE_INVALID');
        }
        $type = match ($row['CardType'] ?? null) {
            'C', 'cCustomer' => 'Pelanggan',
            'S', 'cSupplier' => 'Vendor',
            'L', 'cLid', 'cLead' => null,
            default => throw new DomainException('SAP_RESPONSE_INVALID'),
        };

        return $type === null ? null : ['code' => $code, 'name' => $row['CardName'], 'type' => $type];
    }

    public function firstJournalDate(SapDataSource $source): ?string
    {
        $d = $this->decode($this->send($source, 'GET', 'JournalEntries', ['$select' => 'JdtNum,ReferenceDate', '$orderby' => 'ReferenceDate asc,JdtNum asc', '$top' => 1]));
        if (! isset($d['value']) || ! is_array($d['value']) || count($d['value']) > 1) {
            throw new DomainException('SAP_FIRST_JOURNAL_INVALID');
        }
        if (! $d['value']) {
            return null;
        }
        $date = substr($d['value'][0]['ReferenceDate'] ?? '', 0, 10);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date || ! isset($d['value'][0]['JdtNum'])) {
            throw new DomainException('SAP_FIRST_JOURNAL_INVALID');
        }

        return $date;
    }

    public function lookupSession(SapDataSource $source, float $deadline, callable $operation): mixed
    {
        $previous = $this->lookupDeadline;
        $this->lookupDeadline = $deadline;
        try {
            return $this->session($source, $operation);
        } finally {
            $this->lookupDeadline = $previous;
        }
    }

    public function session(SapDataSource $source, callable $operation): mixed
    {
        if (! $source->is_active || ! $source->credentials || ! Company::whereKey($source->company_id)->where('is_active', true)->exists()) {
            throw new DomainException('SAP_CREDENTIALS_NOT_CONFIGURED');
        }
        app(SapPolicy::class)->assertEnvironment($source->environment);
        $this->cookies = [];
        try {
            $this->authenticate($source);

            return $operation($this);
        } finally {
            if ($this->cookies) {
                try {
                    $this->send($source, 'POST', 'Logout');
                } catch (Throwable) {
                    // Session expires on SAP. No response/cookie/credentials reach logs or jobs.
                }
            }
            $this->cookies = [];
        }
    }

    public function send(SapDataSource $source, string $method, string $resource, #[\SensitiveParameter] array $data = [], ?int $pageSize = null): Response
    {
        $policy = app(SapPolicy::class);
        $policy->assertEnvironment($source->environment);
        $policy->request($method, $resource);
        $endpoint = $policy->endpoint($source->base_url);
        $verify = $source->credentials['verify_tls'] ?? true;
        if (! is_bool($verify)) {
            throw new DomainException('SAP_TLS_POLICY_INVALID');
        }
        if (! $verify && ! $policy->allowsUnverifiedTls($source->environment)) {
            throw new DomainException('SAP_TLS_TESTING_ONLY');
        }
        if ($verify) {
            $verify = config('sap.ca_file') ?: true;
            if ($verify !== true && (! is_string($verify) || ! is_file($verify))) {
                throw new DomainException('SAP_CA_FILE_INVALID');
            }
        }
        $options = ['verify' => $verify, 'allow_redirects' => false, 'proxy' => '', 'decode_content' => true];
        $options['on_headers'] = static function ($response): void {
            if ((int) $response->getHeaderLine('Content-Length') > 20 * 1024 * 1024) {
                throw new DomainException('SAP_RESPONSE_LIMIT');
            }
        };
        $options['progress'] = static function ($total, $downloaded): void {
            if ($downloaded > 20 * 1024 * 1024) {
                throw new DomainException('SAP_RESPONSE_LIMIT');
            }
        };
        if (! filter_var(trim($endpoint['host'], '[]'), FILTER_VALIDATE_IP)) {
            $addresses = array_map(fn ($ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip, $endpoint['ips']);
            $options['curl'] = [CURLOPT_RESOLVE => [$endpoint['host'].':'.$endpoint['port'].':'.implode(',', $addresses)]];
        }
        $tries = $method === 'GET' && $this->lookupDeadline === null ? 3 : 1;
        $renewed = false;
        $readOnly = $method === 'GET' || in_array($resource, ['CompanyService_GetAdminInfo', 'CompanyService_GetCompanyInfo'], true);
        for ($attempt = 1; $attempt <= $tries; $attempt++) {
            app(\App\Services\ManagedJobLease::class)->pulse();
            $requestStarted=microtime(true);
            try {
                $timeout = $this->lookupTimeout($resource);
                $request = Http::acceptJson()->connectTimeout(min(5, $timeout))->timeout($timeout)->withOptions($options)->withCookies($this->cookies, $endpoint['host'])->withHeaders(['Accept-Encoding' => 'gzip, deflate', 'Prefer' => 'odata.maxpagesize='.max(1, min(100, (int) config('sap.page_size', 20), $pageSize ?? 100))]);
                if ($method === 'POST' && $data === [] && in_array($resource, ['CompanyService_GetAdminInfo', 'CompanyService_GetCompanyInfo'], true)) {
                    $response = $request->withBody('{}', 'application/json')->post($source->base_url.'/'.$resource);
                } else {
                    $response = $method === 'GET' ? $request->get($source->base_url.'/'.$resource, $data) : $request->post($source->base_url.'/'.$resource, $data);
                }
                if ($response->successful()) {
                    return $response;
                }
                if ($response->status() === 401 && $readOnly && ! $renewed && $this->cookies !== []) {
                    $renewed = true;
                    $this->authenticate($source);
                    $attempt--;

                    continue;
                }
                if (! in_array($response->status(), [429, 502, 503, 504], true) || $attempt === $tries) {
                    throw new DomainException('SAP_HTTP_'.$response->status());
                }
            } catch (DomainException $e) {
                throw $e;
            } catch (Throwable $error) {
                $this->lookupTimeout($resource);
                $code = $this->transportCode($error);
                if ($attempt === $tries || in_array($code, ['SAP_RESPONSE_LIMIT', 'SAP_TLS_CERTIFICATE_UNTRUSTED', 'SAP_CA_FILE_INVALID', 'SAP_TLS_HANDSHAKE_FAILED'], true)) {
                    throw new DomainException($code);
                }
            } finally {
                app(\App\Services\ManagedJobLease::class)->sap((microtime(true)-$requestStarted)*1000);
            }
            usleep($attempt * 100000);
        }
        throw new DomainException('SAP_REQUEST_FAILED');
    }

    private function lookupTimeout(string $resource): float
    {
        if ($this->lookupDeadline === null) {
            return 30;
        }
        $remaining = ($this->lookupDeadline - hrtime(true)) / 1_000_000_000;
        $remaining -= $resource === 'Logout' ? 0 : 0.5;
        if ($remaining < 0.1) {
            throw new DomainException('SAP_LOOKUP_TIMEOUT');
        }

        return min($resource === 'Logout' ? 0.5 : 8, $remaining);
    }

    private function decode(Response $response): array
    {
        // Bound the decompressed body too; compressed transfer counters are insufficient.
        $stream = $response->toPsrResponse()->getBody();
        $size = $stream->getSize();
        if ($size !== null && $size > 20 * 1024 * 1024) {
            throw new DomainException('SAP_RESPONSE_LIMIT');
        }
        DecimalJson::checkMemoryBudget($size ?? 0);
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $json = '';
        while (! $stream->eof()) {
            $chunk = $stream->read(65536);
            if ($chunk === '' && ! $stream->eof()) {
                throw new DomainException('SAP_RESPONSE_INVALID');
            }
            $length = strlen($json) + strlen($chunk);
            if ($length > 20 * 1024 * 1024) {
                throw new DomainException('SAP_RESPONSE_LIMIT');
            }
            DecimalJson::checkMemoryBudget($length);
            $json .= $chunk;
        }

        return DecimalJson::decode($json);
    }

    /** Retry only an unread oversized collection page, with the identical validated query. */
    private function collectionPage(SapDataSource $source, string $object, array $query, int &$pageSize): array
    {
        while (true) {
            $response = null;
            try {
                $response = $this->send($source, 'GET', $object, $query, $pageSize);

                return $this->decode($response);
            } catch (DomainException $error) {
                if (! in_array($error->getMessage(), ['SAP_MEMORY_BUDGET', 'SAP_RESPONSE_LIMIT'], true) || $pageSize === 1) {
                    throw $error;
                }
                // No rows/progress have been yielded yet. Keep the smaller size for this
                // collection, letting SAP's validated nextLink determine the next offset.
                $pageSize = max(1, intdiv($pageSize, 2));
                unset($error);
            } finally {
                $response?->toPsrResponse()->getBody()->close();
                unset($response);
            }
        }
    }

    private function transportCode(#[\SensitiveParameter] Throwable $error): string
    {
        for ($depth = 0; $error && $depth < 8; $depth++, $error = $error->getPrevious()) {
            if ($error instanceof DomainException && $error->getMessage() === 'SAP_RESPONSE_LIMIT') {
                return 'SAP_RESPONSE_LIMIT';
            }
            $errno = 0;
            if (method_exists($error, 'getHandlerContext')) {
                $errno = (int) ($error->getHandlerContext()['errno'] ?? 0);
            } elseif (preg_match('/^cURL error ([0-9]{1,3}):/', $error->getMessage(), $match)) {
                // Guzzle8 exposes the numeric cURL code in this prefix, not handler context.
                $errno = (int) $match[1];
            }
            $code = match ($errno) {
                6 => 'SAP_HOST_UNRESOLVED',
                7 => 'SAP_CONNECTION_REFUSED',
                28 => 'SAP_CONNECTION_TIMEOUT',
                35 => 'SAP_TLS_HANDSHAKE_FAILED',
                60 => 'SAP_TLS_CERTIFICATE_UNTRUSTED',
                77 => 'SAP_CA_FILE_INVALID',
                default => null,
            };
            if ($code) {
                return $code;
            }
        }

        return 'SAP_TRANSPORT_FAILED';
    }

    /** Bounded AR queries: filters are constructed here, never accepted from request input. */
    public function arSelection(SapDataSource $source, string $object, string $end, string $selection, array $ids = []): \Generator
    {
        yield from $this->documentSelection($source,$object,$end,$selection,$ids,['Invoices','CreditNotes','DownPayments','JournalEntries']);
    }

    public function apSelection(SapDataSource $source,string $object,string $end,string $selection,array $ids=[]): \Generator
    {
        yield from $this->documentSelection($source,$object,$end,$selection,$ids,['PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments','JournalEntries']);
    }

    private function documentSelection(SapDataSource $source,string $object,string $end,string $selection,array $ids,array $allowed): \Generator
    {
        $map = config('sap.objects')[$object] ?? throw new DomainException('SAP_OBJECT_NOT_ALLOWED');
        if (!in_array($object,$allowed,true)) throw new DomainException('SAP_AR_SELECTION_INVALID');
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$end);
        if (!$d||$d->format('Y-m-d')!==$end) throw new DomainException('SAP_AR_SELECTION_INVALID');
        if ($selection==='open'&&$object!=='JournalEntries'&&!$ids) {$filter="DocumentStatus eq 'bost_Open'";}
        elseif ($selection==='identity'&&$ids&&count($ids)<=20) {
            foreach($ids as $id)if(!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id))throw new DomainException('SAP_AR_SELECTION_INVALID');
            $filter='('.implode(' or ',array_map(fn($id)=>$map['key'].' eq '.$id,$ids)).')';
        }else{throw new DomainException('SAP_AR_SELECTION_INVALID');}
        $initial=['$orderby'=>$map['key'].' asc','$filter'=>$filter.' and '.$map['date']." le '".$end."'"];
        $query=$initial;$seen=[];
        $pageSize=max(1,min(100,(int)config('sap.page_size',20)));
        for($page=0;$page<config('sap.max_pages');$page++){
            $data=$this->collectionPage($source,$object,$query,$pageSize);
            if(!isset($data['value'])||!is_array($data['value']))throw new DomainException('SAP_RESPONSE_INVALID');
            foreach($data['value'] as $row){
                $key=(string)($row[$map['key']]??'');$date=substr($row[$map['date']]??'',0,10);$parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
                if(!preg_match('/^[1-9][0-9]{0,9}$/D',$key)||isset($seen[$key]))throw new DomainException('SAP_DUPLICATE_OR_INVALID_KEY');
                if(!$parsed||$parsed->format('Y-m-d')!==$date||$date<'1900-01-01'||$date>$end)throw new DomainException('SAP_RECORD_OUTSIDE_WINDOW');
                if($selection==='identity'&&!in_array($key,array_map('strval',$ids),true)||$selection==='open'&&($row['DocumentStatus']??null)!=='bost_Open')throw new DomainException('SAP_AR_SELECTION_MISMATCH');
                $seen[$key]=true;if(count($seen)>config('sap.max_records'))throw new DomainException('SAP_RECORD_LIMIT');
            }
            $next=$data['@odata.nextLink']??$data['odata.nextLink']??null;yield $data['value'];
            unset($data,$row);
            if($next===null)return;if(!is_string($next))throw new DomainException('SAP_PAGINATION_INVALID');
            $new=app(SapPolicy::class)->nextQuery($source->base_url,$object,$next,$initial,$query);
            if($new===$query)throw new DomainException('SAP_PAGINATION_NOT_ADVANCING');$query=$new;
        }
        throw new DomainException('SAP_PAGE_LIMIT');
    }

    public function rows(SapDataSource $source, string $object, string $start, string $end, callable $progress, array $reconciliationIds = []): array
    {
        $rows = [];
        foreach ($this->pages($source, $object, $start, $end, $progress, $reconciliationIds) as $page) {
            foreach ($page as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** Validate each page before yielding; the sync consumer never accumulates full objects. */
    public function pages(SapDataSource $source, string $object, string $start, string $end, callable $progress, array $reconciliationIds = []): \Generator
    {
        $map = config('sap.objects')[$object] ?? throw new DomainException('SAP_OBJECT_NOT_ALLOWED');
        if ($object === 'InternalReconciliations') {
            if (! $reconciliationIds) {
                throw new DomainException('SAP_RECONCILIATION_IDS_REQUIRED');
            }
            $count = 0;
            foreach ($reconciliationIds as $id) {
                if (! is_int($id) || $id < 1 || $id > 9999999999) {
                    throw new DomainException('SAP_RECONCILIATION_ID_INVALID');
                }
                $row = $this->decode($this->send($source, 'GET', 'InternalReconciliations('.$id.')'));
                $date = substr($row['ReconDate'] ?? '', 0, 10);
                if (($row['ReconNum'] ?? null) !== $id || $date < $start || $date > $end) {
                    throw new DomainException('SAP_RECONCILIATION_ID_OR_WINDOW');
                }
                $progress(++$count);
                yield [$row];
            }

            return;
        }
        $initial = ['$orderby' => $map['key'].' asc'];
        if ($map['date']) {
            $initial['$filter'] = $map['date']." ge '".$start."' and ".$map['date']." le '".$end."'";
        }
        $query = $initial;
        $seen = [];
        $count = 0;
        $pageSize = max(1, min(100, (int) config('sap.page_size', 20)));
        for ($page = 0; $page < config('sap.max_pages'); $page++) {
            $data = $this->collectionPage($source, $object, $query, $pageSize);
            if (! is_array($data) || ! isset($data['value']) || ! is_array($data['value'])) {
                throw new DomainException('SAP_RESPONSE_INVALID');
            }
            foreach ($data['value'] as $row) {
                $key = $row[$map['key']] ?? null;
                if (! is_scalar($key) || strlen((string) $key) > 128 || isset($seen[(string) $key])) {
                    throw new DomainException('SAP_DUPLICATE_OR_INVALID_KEY');
                }
                if ($map['date']) {
                    $date = substr($row[$map['date']] ?? '', 0, 10);
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || $date < $start || $date > $end) {
                        throw new DomainException('SAP_RECORD_OUTSIDE_WINDOW');
                    }
                }
                $seen[(string) $key] = true;
                if (++$count > config('sap.max_records')) {
                    throw new DomainException('SAP_RECORD_LIMIT');
                }
            }
            $progress($count);
            $next = $data['@odata.nextLink'] ?? $data['odata.nextLink'] ?? null;
            yield $data['value'];
            unset($data, $row);
            if ($next === null) {
                return;
            }
            if (! is_string($next)) {
                throw new DomainException('SAP_PAGINATION_INVALID');
            }
            $nextQuery = app(SapPolicy::class)->nextQuery($source->base_url, $object, $next, $initial, $query);
            if ($nextQuery === $query) {
                throw new DomainException('SAP_PAGINATION_NOT_ADVANCING');
            }
            $query = $nextQuery;
        }
        throw new DomainException('SAP_PAGE_LIMIT');
    }
}
