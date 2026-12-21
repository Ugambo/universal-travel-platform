<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Travel insurance plans the agency arranges with an insurer. The insurer underwrites the cover.
        Schema::create('insurance_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('slug', 150);
            $table->string('insurer_name', 200);
            $table->string('plan_type', 30)->default('single_trip');
            $table->json('regions')->nullable();
            $table->string('summary', 500)->nullable();
            $table->text('description')->nullable();
            // [{label, limit}] as stated in the insurer's policy wording.
            $table->json('benefits')->nullable();
            $table->string('excess', 200)->nullable();
            $table->text('exclusions')->nullable();
            $table->unsignedSmallInteger('max_trip_days')->nullable();
            $table->unsignedTinyInteger('min_age')->nullable();
            $table->unsignedTinyInteger('max_age')->nullable();
            // Indicative price set by the agency; null = on request.
            $table->decimal('price', 12, 2)->nullable();
            $table->string('price_basis', 30)->default('per_traveller');
            $table->char('currency', 3);
            $table->string('policy_wording_url', 500)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_plans');
    }
};
