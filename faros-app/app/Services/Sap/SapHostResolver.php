<?php

namespace App\Services\Sap;

class SapHostResolver
{
    public function addresses(string $host): array
    {
        // Use the FAROS server's network/DNS configuration, including intranet names.
        $ipv4 = @gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];

        return array_values(array_unique(array_merge($ipv4, array_column($records, 'ipv6'))));
    }
}
