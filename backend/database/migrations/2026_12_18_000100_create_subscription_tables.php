<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->decimal('price_monthly', 12, 2)->default(0);
            $table->decimal('price_annual', 12, 2)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->unsignedSmallInteger('trial_days')->default(0);
            // NULL limit = unlimited
            $table->unsignedInteger('max_staff')->nullable();
            $table->unsignedInteger('max_bookings_per_month')->nullable();
            $table->unsignedInteger('storage_mb')->nullable();
            $table->boolean('custom_domain_allowed')->default(false);
            $table->json('services')->nullable(); // allowed service keys; NULL = all
            $table->json('features')->nullable(); // feature flags
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('agency_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index(); // trialing | active | past_due | cancelled | expired
            $table->string('billing_cycle', 20); // trial | monthly | annual | custom
            $table->decimal('price', 12, 2)->default(0);
            $table->char('currency', 3);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
