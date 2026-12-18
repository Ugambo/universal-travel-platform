<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agency travel catalogue: destinations, package categories, tour packages with
 * itinerary days and pricing options. Every child row carries agency_id and
 * references its parent through a composite (agency_id, id) foreign key, so the
 * database rejects links between different agencies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('slug', 160);
            $table->char('country_code', 2);
            $table->string('city', 120)->nullable();
            $table->string('scope', 20); // domestic | international (relative to the agency's country)
            $table->string('summary', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('featured_image_url', 500)->nullable();
            $table->json('gallery')->nullable();
            $table->json('attractions')->nullable();
            $table->string('best_season', 150)->nullable();
            $table->text('travel_info')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft'); // draft | published
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status', 'is_featured']);
            $table->index(['agency_id', 'country_code']);
        });

        Schema::create('package_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 110);
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'id']);
        });

        Schema::create('tour_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('destination_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('service_key', 40)->default('tour_packages');
            $table->string('title', 200);
            $table->string('slug', 210);
            $table->string('travel_type', 40)->nullable();
            $table->string('short_description', 500)->nullable();
            $table->longText('description')->nullable();
            $table->string('featured_image_url', 500)->nullable();
            $table->json('gallery')->nullable();
            $table->char('currency', 3);
            $table->decimal('price', 12, 2);
            $table->decimal('discounted_price', 12, 2)->nullable();
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedSmallInteger('duration_nights')->default(0);
            $table->string('departure_location', 150)->nullable();
            $table->date('departure_date')->nullable();
            $table->date('return_date')->nullable();
            $table->unsignedSmallInteger('min_group_size')->nullable();
            $table->unsignedSmallInteger('max_group_size')->nullable();
            $table->text('accommodation')->nullable();
            $table->json('inclusions')->nullable();
            $table->json('exclusions')->nullable();
            $table->text('important_info')->nullable();
            $table->text('cancellation_policy')->nullable();
            $table->string('booking_mode', 20)->default('enquiry'); // enquiry | instant
            $table->string('availability', 20)->default('available'); // available | limited | sold_out | on_request
            $table->unsignedSmallInteger('seats_available')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft'); // draft | published | archived
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status', 'is_featured']);
            $table->index(['agency_id', 'departure_date']);
            $table->foreign(['agency_id', 'destination_id'])->references(['agency_id', 'id'])->on('destinations');
            $table->foreign(['agency_id', 'category_id'])->references(['agency_id', 'id'])->on('package_categories');
        });

        Schema::create('package_itinerary_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('package_id');
            $table->unsignedSmallInteger('day_number');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('meals', 100)->nullable();
            $table->string('accommodation', 200)->nullable();
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
            $table->foreign(['agency_id', 'package_id'])->references(['agency_id', 'id'])->on('tour_packages')->cascadeOnDelete();
            $table->index(['package_id', 'sort_order']);
        });

        Schema::create('package_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('package_id');
            $table->string('price_type', 30); // adult | child | infant | single_occupancy | double_occupancy | group | other
            $table->string('label', 120);
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('min_travellers')->nullable();
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
            $table->foreign(['agency_id', 'package_id'])->references(['agency_id', 'id'])->on('tour_packages')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_prices');
        Schema::dropIfExists('package_itinerary_days');
        Schema::dropIfExists('tour_packages');
        Schema::dropIfExists('package_categories');
        Schema::dropIfExists('destinations');
    }
};
