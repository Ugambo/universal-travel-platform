<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profile pictures for everyone who signs in, date of birth for staff and
 * administrators (customers already have one), and the optional National
 * Identification Number (NIN), encrypted at rest. BVN is deliberately not stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable()->after('phone');
            $table->date('date_of_birth')->nullable()->after('avatar_path');
            $table->text('nin')->nullable()->after('date_of_birth');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->text('nin')->nullable()->after('passport_expiry');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['avatar_path', 'date_of_birth', 'nin']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('nin');
        });
    }
};
