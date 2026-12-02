<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curve_patients', function (Blueprint $table): void {
            $table->string('ghl_sync_hash', 64)->nullable();
        });

        Schema::table('curve_appointments', function (Blueprint $table): void {
            $table->string('ghl_sync_hash', 64)->nullable();
            $table->string('ghl_appointment_status')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('curve_patients', function (Blueprint $table): void {
            $table->dropColumn('ghl_sync_hash');
        });

        Schema::table('curve_appointments', function (Blueprint $table): void {
            $table->dropColumn(['ghl_sync_hash', 'ghl_appointment_status']);
        });
    }
};
