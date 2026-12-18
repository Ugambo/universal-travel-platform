<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('scope', 20); // platform | agency
            $table->string('group', 60);
            $table->string('description');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            // NULL = system role template shared by all agencies (or a platform role).
            // RESTRICT: MySQL disallows cascading actions on the base column of a
            // stored generated column. Agencies are soft-deleted; purges are explicit.
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('agency_scope')->storedAs('IFNULL(agency_id, 0)');
            $table->string('scope', 20); // platform | agency
            $table->string('key', 60);
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
            $table->unique(['agency_scope', 'scope', 'key']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // Customer accounts belong to exactly one agency (white-label: a customer
            // of agency A is unknown to agency B). Staff/platform accounts have NULL
            // and reach agencies through agency_user memberships.
            // RESTRICT: MySQL disallows cascading actions on the base column of a
            // stored generated column. Agencies are soft-deleted; purges are explicit.
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('agency_scope')->storedAs('IFNULL(agency_id, 0)');
            $table->string('type', 20)->index(); // platform | staff | customer
            $table->foreignId('platform_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 50)->nullable();
            $table->string('status', 20)->default('active'); // active | suspended
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_scope', 'email']);
        });

        Schema::create('agency_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('status', 20)->default('active'); // active | invited | disabled
            $table->string('job_title', 120)->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'user_id']);
        });

        Schema::create('user_password_resets', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->timestamp('created_at');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('user_password_resets');
        Schema::dropIfExists('agency_user');
        Schema::dropIfExists('users');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
