<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Global reference data (not tenant-owned): airports with scheduled service, from OurAirports (public domain).
        Schema::create('airports', function (Blueprint $table) {
            $table->id();
            $table->char('iata', 3)->unique();
            $table->string('name', 150);
            $table->string('city', 120)->nullable();
            $table->char('country_code', 2);
            $table->boolean('is_major')->default(false);
            $table->index(['city']);
            $table->index(['name']);
        });
        $this->loadAirports();

        // Per-agency connection to an external inventory provider (flights, hotels, insurance).
        Schema::create('integration_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('provider', 30);
            $table->string('mode', 12)->default('sandbox'); // sandbox | production
            $table->boolean('is_enabled')->default(false);
            $table->text('credentials')->nullable(); // encrypted JSON
            $table->json('settings')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->string('last_check_message', 300)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'category', 'provider']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            // Structured, service-specific request (flight itinerary, hotel stay, insurance cover).
            $table->json('service_details')->nullable()->after('special_requests');
            $table->index(['agency_id', 'service_key']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['agency_id', 'service_key']);
            $table->dropColumn('service_details');
        });
        Schema::dropIfExists('integration_connections');
        Schema::dropIfExists('airports');
    }

    private function loadAirports(): void
    {
        $file = database_path('data/airports.csv');
        if (! is_readable($file)) {
            return;
        }
        $handle = fopen($file, 'r');
        fgetcsv($handle);
        $rows = [];
        while (($r = fgetcsv($handle)) !== false) {
            [$iata, $name, $city, $country, $major] = $r;
            $rows[] = ['iata' => $iata, 'name' => $name, 'city' => $city ?: null, 'country_code' => $country, 'is_major' => $major === '1'];
            if (count($rows) === 500) {
                DB::table('airports')->insert($rows);
                $rows = [];
            }
        }
        fclose($handle);
        if ($rows) {
            DB::table('airports')->insert($rows);
        }
    }
};
