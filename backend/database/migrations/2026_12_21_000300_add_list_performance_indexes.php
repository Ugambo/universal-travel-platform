<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the default sort of each large list (newest first) and for the
 * platform-wide reports, found by query-plan review on synthetic volume
 * (docs/performance.md). InnoDB appends the primary key to every secondary index,
 * so (agency_id, created_at) also serves "created_at desc, id desc". Soft-deleted
 * tables lead with (agency_id, deleted_at): every query filters "deleted_at is null",
 * and with it in the index the page count is read from the index alone.
 */
return new class extends Migration
{
    private const INDEXES = [
        // Platform reports count bookings per period, agency and service across all agencies:
        // covering, so they read the index only.
        'bookings' => [['agency_id', 'deleted_at', 'created_at'], ['agency_id', 'travel_date'], ['agency_id', 'total'], ['created_at', 'deleted_at', 'agency_id', 'service_key']],
        'payments' => [['agency_id', 'created_at'], ['paid_at']],
        'quotations' => [['agency_id', 'sent_at'], ['agency_id', 'responded_at']],
        'customers' => [['agency_id', 'deleted_at', 'created_at']],
        'visa_applications' => [['agency_id', 'created_at']],
        'audit_logs' => [['created_at']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $t) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $t->index($columns, is_string($name) ? $name : null);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $t) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $t->dropIndex(is_string($name) ? $name : $columns);
                }
            });
        }
    }
};
