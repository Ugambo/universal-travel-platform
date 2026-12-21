<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_subscriptions', function (Blueprint $table) {
            $table->timestamp('grace_ends_at')->nullable()->after('ends_at');
            $table->timestamp('cancel_requested_at')->nullable()->after('cancelled_at');
            $table->timestamp('renewal_reminded_at')->nullable()->after('auto_renew');
            $table->index(['status', 'ends_at']);
        });

        // Agency requests to change plan or renew, and changes scheduled for the end of a period.
        Schema::create('subscription_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('from_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('to_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('kind', 20); // upgrade | downgrade | change | renewal
            $table->string('billing_cycle', 20); // monthly | annual
            $table->string('status', 20)->index(); // pending | scheduled | applied | rejected | withdrawn
            $table->timestamp('effective_at')->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });

        // What happened to an agency's subscription, in order (renewals, changes, expiry…).
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->json('data')->nullable();
            $table->string('actor_type', 20); // agency | platform | system
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['agency_id', 'id']);
        });

        // Only features the platform enforces are kept on plans.
        foreach (DB::table('subscription_plans')->get(['id', 'key', 'features']) as $plan) {
            $basic = in_array($plan->key, ['starter'], true);
            DB::table('subscription_plans')->where('id', $plan->id)->update([
                'features' => json_encode(['online_payments' => true, 'integrations' => ! $basic]),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscription_changes');
        Schema::table('agency_subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'ends_at']);
            $table->dropColumn(['grace_ends_at', 'cancel_requested_at', 'renewal_reminded_at']);
        });
    }
};
