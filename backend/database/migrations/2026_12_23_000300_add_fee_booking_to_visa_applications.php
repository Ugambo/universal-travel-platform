<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The booking through which an application's fees are quoted and paid online. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_booking_id')->nullable()->after('customer_id');
            $table->foreign('fee_booking_id')->references('id')->on('bookings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->dropForeign(['fee_booking_id']);
            $table->dropColumn('fee_booking_id');
        });
    }
};
