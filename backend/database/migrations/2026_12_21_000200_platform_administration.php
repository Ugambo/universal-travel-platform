<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Support requests from agencies to the platform operator.
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $t->string('reference', 20)->unique();
            $t->string('subject', 160);
            $t->string('category', 20);
            $t->string('priority', 10)->default('normal');
            $t->string('status', 20)->default('open');
            $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_activity_at')->nullable();
            $t->string('last_reply_by', 10)->nullable(); // agency | platform
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['agency_id', 'id']);
            $t->index(['status', 'last_activity_at']);
            $t->index(['agency_id', 'status']);
        });

        Schema::create('support_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('support_ticket_id');
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('author_type', 10); // agency | platform
            $t->text('body');
            $t->boolean('is_internal')->default(false); // platform-only notes
            $t->timestamp('created_at')->nullable();
            $t->foreign(['agency_id', 'support_ticket_id'])->references(['agency_id', 'id'])->on('support_tickets')->cascadeOnDelete();
            $t->index(['support_ticket_id', 'id']);
        });

        // System notifications published by the platform to agency staff.
        Schema::create('platform_announcements', function (Blueprint $t) {
            $t->id();
            $t->string('title', 160);
            $t->text('body');
            $t->string('level', 10)->default('info'); // info | warning | critical
            $t->json('plan_keys')->nullable(); // null = every agency
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('emailed_at')->nullable();
            $t->unsignedInteger('emailed_count')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['published_at', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_announcements');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
