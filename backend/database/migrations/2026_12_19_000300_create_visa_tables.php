<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Visa assistance services the agency offers, per destination country and category.
        Schema::create('visa_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->char('country_code', 2);
            $table->string('visa_category', 30);
            $table->string('name', 200);
            $table->string('slug', 150);
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            // [{label, description, required}] — what the applicant must provide.
            $table->json('requirements')->nullable();
            $table->string('processing_time', 150)->nullable();
            $table->string('validity', 150)->nullable();
            $table->string('entry_type', 20)->nullable();
            $table->string('max_stay', 150)->nullable();
            // The agency's own service fee, and an indicative government/embassy fee.
            $table->decimal('service_fee', 12, 2)->nullable();
            $table->decimal('government_fee', 12, 2)->nullable();
            $table->char('currency', 3);
            $table->text('important_notes')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status', 'country_code']);
        });

        Schema::create('visa_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 20);
            $table->unsignedBigInteger('visa_service_id')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // What the service said when the customer applied (name, fees, requirements).
            $table->json('service_snapshot');
            $table->char('destination_country', 2);
            $table->string('visa_category', 30);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email', 255);
            $table->string('phone', 50)->nullable();
            $table->date('date_of_birth');
            $table->char('nationality', 2);
            $table->text('passport_number'); // encrypted cast
            $table->date('passport_expiry');
            $table->date('travel_date')->nullable();
            $table->date('return_date')->nullable();
            $table->string('purpose', 2000)->nullable();
            $table->string('status', 30)->default('submitted');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('internal_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'reference']);
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status']);
            $table->index(['agency_id', 'customer_id']);
            $table->foreign(['agency_id', 'visa_service_id'])->references(['agency_id', 'id'])->on('visa_services');
            $table->foreign(['agency_id', 'customer_id'])->references(['agency_id', 'id'])->on('customers');
        });

        // Supporting documents. Files live on the private disk, never under public storage.
        Schema::create('visa_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('visa_application_id');
            $table->string('requirement', 200)->nullable();
            $table->string('original_name', 255);
            $table->string('disk', 30);
            $table->string('path', 500);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->string('uploaded_by_type', 20); // customer | staff
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending_review');
            $table->string('review_note', 1000)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->foreign(['agency_id', 'visa_application_id'])->references(['agency_id', 'id'])->on('visa_applications')->cascadeOnDelete();
            $table->index(['visa_application_id', 'id']);
        });

        Schema::create('visa_application_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('visa_application_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor_type', 20); // staff | customer | system
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 2000)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['agency_id', 'visa_application_id'], 'visa_history_application_fk')->references(['agency_id', 'id'])->on('visa_applications')->cascadeOnDelete();
            $table->index(['visa_application_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_application_status_history');
        Schema::dropIfExists('visa_application_documents');
        Schema::dropIfExists('visa_applications');
        Schema::dropIfExists('visa_services');
    }
};
