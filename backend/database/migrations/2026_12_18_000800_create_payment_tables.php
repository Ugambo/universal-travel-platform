<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Payments: per-agency gateway credentials (encrypted), payments, refunds,
| received webhook events (for idempotency) and per-agency document number
| sequences. No card data is ever stored: card entry happens on the gateway's
| hosted checkout page.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('amount_refunded', 12, 2)->default(0)->after('amount_paid');
            $table->decimal('deposit_amount', 12, 2)->nullable()->after('amount_refunded');
            $table->string('invoice_number', 30)->nullable()->after('deposit_amount');
            $table->timestamp('invoice_issued_at')->nullable()->after('invoice_number');
            $table->unique(['agency_id', 'invoice_number']);
        });

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20); // paystack | flutterwave | stripe
            $table->string('mode', 10)->default('test'); // test | live
            $table->boolean('is_enabled')->default(false);
            $table->string('public_key', 255)->nullable();
            $table->text('secret_key')->nullable(); // encrypted cast
            $table->text('webhook_secret')->nullable(); // encrypted cast
            $table->json('currencies')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->string('last_check_message', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['agency_id', 'gateway']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('reference', 30)->unique();
            $table->string('gateway', 20); // paystack | flutterwave | stripe | manual
            $table->string('mode', 10)->nullable(); // gateway mode at the time of payment
            $table->string('method', 30)->nullable(); // card, bank_transfer, cash, ...
            $table->string('purpose', 10); // full | deposit | balance
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('pending');
            $table->string('gateway_session_id', 191)->nullable();
            $table->string('gateway_transaction_id', 191)->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('gateway_status', 50)->nullable();
            $table->string('gateway_message', 255)->nullable();
            $table->string('external_reference', 100)->nullable(); // manual: bank/teller reference
            $table->text('note')->nullable();
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->string('receipt_number', 30)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->string('actor_type', 20); // customer | staff
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id']);
            $table->unique(['agency_id', 'receipt_number']);
            // One gateway transaction can never be credited to two payments.
            $table->unique(['agency_id', 'gateway', 'gateway_transaction_id']);
            $table->index(['agency_id', 'status']);
            $table->index(['agency_id', 'paid_at']);
            $table->foreign(['agency_id', 'booking_id'])->references(['agency_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->foreign(['agency_id', 'customer_id'])->references(['agency_id', 'id'])->on('customers');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('payment_id')->nullable(); // null while only requested by the customer
            $table->string('reference', 30)->unique();
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2)->nullable(); // null = customer asked for "everything refundable"
            $table->string('status', 20); // requested | processing | succeeded | failed | rejected
            $table->text('reason');
            $table->string('requested_via', 20); // customer | staff
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('gateway_refund_id', 191)->nullable();
            $table->string('gateway_status', 50)->nullable();
            $table->string('external_reference', 100)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'status']);
            $table->foreign(['agency_id', 'booking_id'])->references(['agency_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->foreign(['agency_id', 'payment_id'])->references(['agency_id', 'id'])->on('payments')->cascadeOnDelete();
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('event_key', 191);
            $table->string('event_type', 100);
            $table->string('subject', 191)->nullable(); // payment or refund reference it concerned
            $table->string('outcome', 30)->default('received');
            $table->timestamps();

            $table->unique(['agency_id', 'gateway', 'event_key']);
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['agency_id', 'type', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_gateways');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['agency_id', 'invoice_number']);
            $table->dropColumn(['amount_refunded', 'deposit_amount', 'invoice_number', 'invoice_issued_at']);
        });
    }
};
