<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->string('name', 150);
            $table->string('email');
            $table->string('phone', 50)->nullable();
            $table->string('service_key', 50)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('message');
            $table->date('travel_date')->nullable();
            $table->unsignedSmallInteger('travellers')->nullable();
            $table->string('status', 20)->default('new'); // new | in_progress | closed
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('internal_notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'reference']);
            $table->index(['agency_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_enquiries');
    }
};
