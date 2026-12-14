<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ghl_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('ghl_location_id')->unique();
            $table->text('access_token');
            $table->string('calendar_id')->nullable();
            $table->json('calendar_ids')->nullable();
            $table->string('pipeline_id')->nullable();
            $table->string('appointment_stage_id')->nullable();
            $table->string('assigned_user_id')->nullable();
            $table->string('curve_clinic_id')->nullable()->index();
            $table->string('curve_provider_id')->nullable();
            $table->string('curve_operatory_id')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ghl_locations');
    }
};