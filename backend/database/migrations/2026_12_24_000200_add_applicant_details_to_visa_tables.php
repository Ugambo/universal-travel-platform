<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The details most visa forms ask for, a per-service passport validity rule,
 * and where each application document came from. Columns are nullable so
 * applications made before this change stay valid; new ones are validated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visa_services', function (Blueprint $table) {
            // Months the passport must remain valid after the return (or travel) date; null = only "not expired".
            $table->unsignedTinyInteger('passport_validity_months')->nullable()->after('max_stay');
        });
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->string('gender', 20)->nullable()->after('last_name');
            $table->string('place_of_birth', 150)->nullable()->after('date_of_birth');
            $table->string('marital_status', 20)->nullable()->after('place_of_birth');
            $table->char('passport_issuing_country', 2)->nullable()->after('passport_number');
            $table->date('passport_issue_date')->nullable()->after('passport_issuing_country');
            $table->text('home_address')->nullable()->after('phone'); // encrypted cast
            $table->string('occupation', 150)->nullable()->after('home_address');
            $table->string('employer', 300)->nullable()->after('occupation');
            $table->string('accommodation', 500)->nullable()->after('purpose');
            $table->string('funding_source', 20)->nullable()->after('accommodation');
            $table->string('sponsor_details', 500)->nullable()->after('funding_source');
            $table->boolean('previous_refusal')->nullable()->after('sponsor_details');
            $table->text('refusal_details')->nullable()->after('previous_refusal'); // encrypted cast
            $table->string('emergency_contact_name', 150)->nullable()->after('refusal_details');
            $table->string('emergency_contact_phone', 50)->nullable()->after('emergency_contact_name');
        });
        Schema::table('visa_application_documents', function (Blueprint $table) {
            // upload | profile (copied from the customer's passport documents)
            $table->string('source', 20)->default('upload')->after('requirement');
        });
    }

    public function down(): void
    {
        Schema::table('visa_application_documents', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('visa_applications', fn (Blueprint $table) => $table->dropColumn([
            'gender', 'place_of_birth', 'marital_status', 'passport_issuing_country', 'passport_issue_date', 'home_address', 'occupation', 'employer',
            'accommodation', 'funding_source', 'sponsor_details', 'previous_refusal', 'refusal_details', 'emergency_contact_name', 'emergency_contact_phone',
        ]));
        Schema::table('visa_services', fn (Blueprint $table) => $table->dropColumn('passport_validity_months'));
    }
};
