<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Bookings, travellers, status history and quotations. Every child row carries
| agency_id and references its parent through a composite (agency_id, id) foreign
| key, so the database itself refuses cross-agency links.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 20);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('package_id')->nullable();
            $table->string('service_key', 50);
            $table->string('package_title', 200)->nullable(); // snapshot at booking time
            $table->string('destination_text', 200)->nullable();
            $table->date('travel_date')->nullable();
            $table->date('return_date')->nullable();
            $table->unsignedSmallInteger('adults')->default(1);
            $table->unsignedSmallInteger('children')->default(0);
            $table->unsignedSmallInteger('infants')->default(0);
            $table->text('special_requests')->nullable();
            $table->string('source', 20)->default('website'); // website | admin
            $table->string('status', 40)->default('enquiry');
            $table->string('payment_status', 30)->default('unpaid');
            $table->char('currency', 3);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('taxes', 12, 2)->default(0);
            $table->decimal('fees', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('accepted_quotation_id')->nullable();
            // Contact snapshot (the CRM record can change later).
            $table->string('contact_name', 200);
            $table->string('contact_email');
            $table->string('contact_phone', 50)->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['agency_id', 'reference']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status']);
            $table->index(['agency_id', 'created_at']);
            $table->foreign(['agency_id', 'customer_id'])->references(['agency_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->foreign(['agency_id', 'package_id'])->references(['agency_id', 'id'])->on('tour_packages');
        });

        Schema::create('booking_travellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->string('traveller_type', 10)->default('adult'); // adult | child | infant
            $table->string('title', 10)->nullable();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->char('nationality', 2)->nullable();
            $table->text('passport_number')->nullable(); // encrypted cast
            $table->date('passport_expiry')->nullable();
            $table->boolean('is_lead')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign(['agency_id', 'booking_id'])->references(['agency_id', 'id'])->on('bookings')->cascadeOnDelete();
        });

        Schema::create('booking_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('actor_type', 20); // staff | customer | system
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['agency_id', 'booking_id'])->references(['agency_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->index(['booking_id', 'id']);
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->string('reference', 30);
            $table->unsignedSmallInteger('version');
            $table->string('status', 20)->default('draft'); // draft | sent | accepted | rejected | expired | superseded
            $table->char('currency', 3);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('taxes', 12, 2)->default(0);
            $table->decimal('fees', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('response_note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['agency_id', 'reference']);
            $table->unique(['agency_id', 'id']);
            $table->unique(['booking_id', 'version']);
            $table->foreign(['agency_id', 'booking_id'])->references(['agency_id', 'id'])->on('bookings')->cascadeOnDelete();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('quotation_id');
            $table->string('description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign(['agency_id', 'quotation_id'])->references(['agency_id', 'id'])->on('quotations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('booking_status_history');
        Schema::dropIfExists('booking_travellers');
        Schema::dropIfExists('bookings');
    }
};
