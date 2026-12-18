<?php

namespace App\Modules\Agencies\Services;

/** Resolves DNS TXT records. Bound to a real resolver; swappable in tests. */
interface DnsTxtLookup
{
    /** @return list<string> */
    public function txtRecords(string $host): array;
}
