<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 30);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('city', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('nationality', 2)->nullable();
            // Encrypted at rest (Laravel encrypted cast); never returned by public APIs.
            $table->text('passport_number')->nullable();
            $table->date('passport_expiry')->nullable();
            $table->string('source', 30)->default('admin'); // admin | website | import
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'reference']);
            $table->unique(['agency_id', 'email']);
            $table->unique(['agency_id', 'id']); // target for composite tenant FKs
            $table->index(['agency_id', 'last_name']);
        });

        Schema::create('travellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('title', 10)->nullable();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('relationship', 40)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('nationality', 2)->nullable();
            $table->text('passport_number')->nullable();
            $table->date('passport_expiry')->nullable();
            $table->timestamps();
            // Composite FK: a traveller can only reference a customer of the SAME agency.
            $table->foreign(['agency_id', 'customer_id'])->references(['agency_id', 'id'])->on('customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travellers');
        Schema::dropIfExists('customers');
    }
};
