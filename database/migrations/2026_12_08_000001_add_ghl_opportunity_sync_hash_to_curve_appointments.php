<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curve_appointments', function (Blueprint $table): void {
            $table->string('ghl_opportunity_sync_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('curve_appointments', function (Blueprint $table): void {
            $table->dropColumn('ghl_opportunity_sync_hash');
        });
    }
};
