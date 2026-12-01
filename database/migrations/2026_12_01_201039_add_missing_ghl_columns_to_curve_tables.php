<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('curve_patients', function (Blueprint $table) {
            if (!Schema::hasColumn('curve_patients', 'ghl_synced_at')) {
                $table->timestamp('ghl_synced_at')->nullable()->after('raw');
            }
        });

        Schema::table('curve_appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('curve_appointments', 'ghl_appointment_id')) {
                $table->string('ghl_appointment_id')->nullable()->after('curve_id')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('curve_patients', function (Blueprint $table) {
            if (Schema::hasColumn('curve_patients', 'ghl_synced_at')) {
                $table->dropColumn('ghl_synced_at');
            }
        });

        Schema::table('curve_appointments', function (Blueprint $table) {
            if (Schema::hasColumn('curve_appointments', 'ghl_appointment_id')) {
                $table->dropColumn('ghl_appointment_id');
            }
        });
    }
};