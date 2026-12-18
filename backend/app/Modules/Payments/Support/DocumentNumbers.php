<?php

namespace App\Modules\Payments\Support;

use App\Modules\Agencies\Models\Agency;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free, per-agency, per-year document numbers (INV-2026-000001).
 * Must be called inside a database transaction: the sequence row stays
 * locked until the caller commits, so two documents never share a number.
 */
class DocumentNumbers
{
    public function next(Agency $agency, string $type, string $prefix): string
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Document numbers must be allocated inside a transaction.');
        }
        $year = (int) now($agency->timezone ?: 'UTC')->format('Y');
        $key = ['agency_id' => $agency->getKey(), 'type' => $type, 'year' => $year];
        DB::table('document_sequences')->insertOrIgnore($key + ['last_number' => 0]);
        $current = (int) DB::table('document_sequences')->where($key)->lockForUpdate()->value('last_number');
        DB::table('document_sequences')->where($key)->update(['last_number' => $current + 1]);

        return sprintf('%s-%d-%06d', $prefix, $year, $current + 1);
    }
}
