<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS / WhatsApp updates to customers, and the customer's consent to receive them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('text_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('channel', 20); // sms | whatsapp
            $table->string('mode', 20); // sandbox (never sent) | production
            $table->string('to', 20);
            $table->string('event', 80);
            $table->text('body');
            $table->string('status', 20); // sandbox | queued | sending | sent | failed
            $table->string('provider_message_id', 120)->nullable();
            $table->string('error', 300)->nullable();
            $table->nullableMorphs('subject');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'created_at']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('text_updates')->default(false)->after('marketing_opt_in');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('text_messages');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('text_updates');
        });
    }
};
