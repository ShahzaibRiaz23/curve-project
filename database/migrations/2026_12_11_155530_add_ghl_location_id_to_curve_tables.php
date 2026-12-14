<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('curve_patients') && !Schema::hasColumn('curve_patients', 'ghl_location_id')) {
            Schema::table('curve_patients', function (Blueprint $table) {
                $table->string('ghl_location_id')->nullable()->index()->after('ghl_contact_id');
            });
        }

        if (Schema::hasTable('curve_appointments') && !Schema::hasColumn('curve_appointments', 'ghl_location_id')) {
            Schema::table('curve_appointments', function (Blueprint $table) {
                $table->string('ghl_location_id')->nullable()->index()->after('ghl_appointment_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('curve_patients') && Schema::hasColumn('curve_patients', 'ghl_location_id')) {
            Schema::table('curve_patients', function (Blueprint $table) {
                $table->dropColumn('ghl_location_id');
            });
        }

        if (Schema::hasTable('curve_appointments') && Schema::hasColumn('curve_appointments', 'ghl_location_id')) {
            Schema::table('curve_appointments', function (Blueprint $table) {
                $table->dropColumn('ghl_location_id');
            });
        }
    }
};