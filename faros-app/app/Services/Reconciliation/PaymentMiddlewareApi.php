<?php

namespace App\Services\Reconciliation;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;

final class PaymentMiddlewareApi
{
    public function endpoint(string $operation): string
    {
        $url = trim((string) config('z_payments.api_urls.'.$operation));
        $parts = parse_url($url);
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new DomainException('Alamat API pembayaran belum tersedia atau tidak valid.');
        }

        return $url;
    }

    public function cashFlows(string $companyDb): array
    {
        $this->assertDummy($companyDb);
        $response = $this->send($this->endpoint('cash_flow'), json_encode([['DB' => $companyDb]], JSON_THROW_ON_ERROR));
        $items = $response['data'] ?? null;
        if (($response['companydb'] ?? null) !== $companyDb || ! is_array($items) || ! array_is_list($items) || count($items) > 2000) {
            throw new DomainException('Respons daftar Cash Flow tidak sesuai dengan CompanyDB terpilih.');
        }

        $options = [];
        foreach ($items as $item) {
            $id = $item['CFWId'] ?? null;
            $name = $item['CFWName'] ?? null;
            if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^[1-9][0-9]{0,8}$/D', (string) $id)
                || ! is_string($name) || trim($name) === '' || strlen($name) > 512 || isset($options[$id])) {
                throw new DomainException('Respons daftar Cash Flow memuat entri yang tidak valid.');
            }
            $options[$id] = $name;
        }

        return $options;
    }

    public function submitIncoming(string $url, string $companyDb, string $body, array $expected): array
    {
        $this->assertDummy($companyDb);
        $response = $this->send($url, $body);
        $echoes = $response['json_sap'] ?? null;
        $echo = $echoes[0] ?? null;
        if (($response['companydb'] ?? null) !== $companyDb || ! is_array($echoes) || count($echoes) !== 1 || ! is_array($echo)
            || ($echo['DB'] ?? null) !== $companyDb || ($echo['NoIP'] ?? null) !== $expected['NoIP']
            || ($echo['CustCode'] ?? null) !== $expected['CustCode'] || ($echo['User'] ?? null) !== $expected['User']
            || ! in_array($echo['CashFlowID'] ?? null, [$expected['CashFlowID'], (string) $expected['CashFlowID']], true)
            || ($echo['Invoice'][0]['NoAR'] ?? null) !== $expected['Invoice'][0]['NoAR']) {
            throw new DomainException('Konfirmasi API IP belum dapat dicocokkan dengan usulan.');
        }

        return [
            'payment_type' => 'IP',
            'company_db' => $companyDb,
            'sap_doc_entry' => $this->documentId($response['docentry'] ?? null),
            'sap_doc_number' => $this->documentId($response['docnum'] ?? null),
        ];
    }

    private function assertDummy(string $companyDb): void
    {
        abort_unless(app(PaymentSubmissionScope::class)->allowsCompanyDb($companyDb), 403);
    }

    private function documentId(mixed $value): string
    {
        if ((! is_int($value) && ! is_string($value)) || ! preg_match('/^[1-9][0-9]{0,19}$/D', (string) $value)) {
            throw new DomainException('Nomor dokumen pada konfirmasi API IP tidak valid.');
        }

        return (string) $value;
    }

    private function send(string $url, string $body): array
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->withOptions(['proxy' => ''])
                ->connectTimeout(4)->timeout(15)->withBody($body, 'application/json')->post($url);
            $contents = $response->body();
            $data = $response->successful() && strlen($contents) <= 2_000_000
                ? json_decode($contents, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING) : null;
        } catch (ConnectionException|JsonException) {
            $data = null;
        }
        if (! is_array($data) || ! in_array($data['returncode'] ?? null, [200, '200'], true)) {
            throw new DomainException('API pembayaran belum memberi respons sukses yang valid.');
        }

        return $data;
    }
}
