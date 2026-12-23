<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            // Authenticator-app secret, encrypted with APP_KEY. Set when setup starts; active once confirmed.
            $t->text('two_factor_secret')->nullable()->after('password');
            // SHA-256 hashes of the unused one-time recovery codes, encrypted as a JSON list.
            $t->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $t->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            // Time step of the last accepted code: the same code cannot be used twice.
            $t->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
        });
        Schema::table('agencies', function (Blueprint $t) {
            // When on, staff must turn on two-step sign-in before they can use this agency's console.
            $t->boolean('require_two_factor')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $t) {
            $t->dropColumn('require_two_factor');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']);
        });
    }
};
