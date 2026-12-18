<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('group', 50);
            $table->string('key', 80);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'group', 'key']);
        });

        Schema::create('agency_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('service_key', 50);
            $table->boolean('enabled')->default(false);
            $table->string('booking_mode', 20)->default('enquiry'); // enquiry | instant
            $table->string('display_name', 120)->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'service_key']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('agency_modules');
        Schema::dropIfExists('agency_settings');
    }
};
