<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hotels the agency lists and requests on the customer's behalf.
        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('destination_id')->nullable();
            $table->string('name', 200);
            $table->string('slug', 150);
            $table->string('property_type', 30)->default('hotel');
            $table->unsignedTinyInteger('star_rating')->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 120);
            $table->char('country_code', 2);
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('featured_image_url', 500)->nullable();
            $table->json('gallery')->nullable();
            $table->json('amenities')->nullable();
            $table->string('check_in_time', 5)->nullable();
            $table->string('check_out_time', 5)->nullable();
            $table->text('policies')->nullable();
            $table->text('cancellation_policy')->nullable();
            $table->char('currency', 3);
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status', 'city']);
            $table->foreign(['agency_id', 'destination_id'])->references(['agency_id', 'id'])->on('destinations');
        });

        Schema::create('hotel_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('hotel_id');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('max_adults')->default(2);
            $table->unsignedTinyInteger('max_children')->default(0);
            $table->string('bed_type', 80)->nullable();
            $table->unsignedSmallInteger('size_sqm')->nullable();
            $table->string('board_basis', 20)->default('room_only');
            $table->json('amenities')->nullable();
            $table->json('images')->nullable();
            // Indicative nightly rate set by the agency; null = price on request.
            $table->decimal('price_per_night', 12, 2)->nullable();
            $table->string('availability', 20)->default('on_request');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['agency_id', 'id']);
            $table->index(['hotel_id', 'sort_order']);
            $table->foreign(['agency_id', 'hotel_id'])->references(['agency_id', 'id'])->on('hotels')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_rooms');
        Schema::dropIfExists('hotels');
    }
};
