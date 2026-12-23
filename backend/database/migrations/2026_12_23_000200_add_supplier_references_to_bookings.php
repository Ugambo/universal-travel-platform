<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Airline, hotel or other supplier references the agency records for a booking (shown on the confirmation). */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('supplier_references')->nullable()->after('service_details');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('supplier_references');
        });
    }
};
