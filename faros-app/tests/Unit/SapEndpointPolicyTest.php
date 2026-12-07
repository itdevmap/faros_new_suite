<?php

namespace Tests\Unit;

use App\Services\Sap\SapHostResolver;
use App\Services\Sap\SapPolicy;
use DomainException;
use Tests\TestCase;

class SapEndpointPolicyTest extends TestCase
{
    public function test_url_registration_validation_needs_no_dns_or_server_map(): void
    {
        config(['sap.endpoints' => []]);
        $this->mock(SapHostResolver::class)->shouldNotReceive('addresses');
        $policy = app(SapPolicy::class);
        foreach (['https://sap01:50000/b1s/v1', 'https://sap.company.internal:50000/b1s/v2', 'https://10.20.30.40:50000/b1s/v2', 'https://[fd12::25]:50000/b1s/v2'] as $url) {
            $this->assertSame(50000, $policy->address($url)['port']);
        }
    }

    public function test_normal_public_and_private_ip_targets_do_not_require_dns(): void
    {
        config(['sap.endpoints' => []]);
        $this->mock(SapHostResolver::class)->shouldNotReceive('addresses');
        foreach (['10.20.30.40', '172.20.3.4', '192.168.1.10', '192.0.2.10', 'fd12::25', '2001:db8::25'] as $ip) {
            $host = str_contains($ip, ':') ? '['.$ip.']' : $ip;
            $this->assertSame([$ip], app(SapPolicy::class)->endpoint('https://'.$host.':50000/b1s/v2')['ips']);
        }
    }

    public function test_malformed_local_metadata_and_ambiguous_targets_are_rejected_without_dns(): void
    {
        $this->mock(SapHostResolver::class)->shouldNotReceive('addresses');
        $urls = ['http://sap.example/b1s/v2', 'https://u:p@sap.example/b1s/v2', 'https://sap.example:0/b1s/v2', 'https://sap.example/b1s/v2/', 'https://sap.example/b1s/v2?x=1', 'https://sap.example/b1s/v2#x', 'https://sap.example/not-sap', 'https://localhost/b1s/v2', 'https://sub.localhost/b1s/v2', 'https://2130706433/b1s/v2', 'https://127.1/b1s/v2', 'https://0177.0.0.1/b1s/v2', 'https://0x7f000001/b1s/v2'];
        foreach (['127.0.0.1', '127.4.5.6', '0.0.0.0', '0.1.2.3', '169.254.169.254', '224.0.0.1', '255.255.255.255', '::', '::1', 'fe80::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:169.254.169.254', '64:ff9b::a9fe:a9fe', '2002:7f00:1::', '2001:0::1'] as $ip) {
            $urls[] = 'https://'.(str_contains($ip, ':') ? '['.$ip.']' : $ip).'/b1s/v2';
        }
        foreach ($urls as $url) {
            try {
                app(SapPolicy::class)->address($url);
                $this->fail('Unsafe target was accepted.');
            } catch (DomainException $e) {
                $this->assertContains($e->getMessage(), ['SAP_ENDPOINT_INVALID', 'SAP_ENDPOINT_UNSAFE']);
            }
        }
    }

    public function test_dns_result_is_validated_and_retained_for_pinning(): void
    {
        config(['sap.endpoints' => []]);
        $this->mock(SapHostResolver::class)->shouldReceive('addresses')->once()->with('sap.example')->andReturn(['192.168.2.30', 'fd12::30', '192.168.2.30']);
        $endpoint = app(SapPolicy::class)->endpoint('https://sap.example:50000/b1s/v2');
        $this->assertSame('sap.example', $endpoint['host']);
        $this->assertSame(['192.168.2.30', 'fd12::30'], $endpoint['ips']);
    }

    public function test_mixed_safe_and_metadata_dns_result_cannot_bypass_target_validation(): void
    {
        config(['sap.endpoints' => []]);
        $this->mock(SapHostResolver::class)->shouldReceive('addresses')->once()->andReturn(['192.168.2.30', '169.254.169.254']);
        $this->expectExceptionMessage('SAP_ENDPOINT_UNSAFE');
        app(SapPolicy::class)->endpoint('https://sap.example:50000/b1s/v2');
    }

    public function test_dns_failure_is_a_sanitized_actionable_code(): void
    {
        config(['sap.endpoints' => []]);
        $this->mock(SapHostResolver::class)->shouldReceive('addresses')->once()->andReturn([]);
        $this->expectExceptionMessage('SAP_HOST_UNRESOLVED');
        app(SapPolicy::class)->endpoint('https://sap.example:50000/b1s/v2');
    }

    public function test_optional_override_is_supported_but_does_not_bypass_ip_safety(): void
    {
        config(['sap.endpoints' => ['sap.example:50000' => ['192.168.2.30']]]);
        $this->mock(SapHostResolver::class)->shouldNotReceive('addresses');
        $this->assertSame(['192.168.2.30'], app(SapPolicy::class)->endpoint('https://sap.example:50000/b1s/v2')['ips']);
        config(['sap.endpoints' => ['sap.example:50000' => ['127.0.0.1']]]);
        $this->expectExceptionMessage('SAP_ENDPOINT_UNSAFE');
        app(SapPolicy::class)->endpoint('https://sap.example:50000/b1s/v2');
    }
}
