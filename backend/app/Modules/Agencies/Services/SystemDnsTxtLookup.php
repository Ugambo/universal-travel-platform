<?php

namespace App\Modules\Agencies\Services;

class SystemDnsTxtLookup implements DnsTxtLookup
{
    public function txtRecords(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);
        if (! is_array($records)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($r) => $r['txt'] ?? (isset($r['entries']) ? implode('', $r['entries']) : null), $records)));
    }
}
