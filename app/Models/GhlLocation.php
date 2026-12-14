<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GhlLocation extends Model
{
    protected $fillable = [
        'name',
        'ghl_location_id',
        'access_token',
        'calendar_id',
        'calendar_ids',
        'pipeline_id',
        'appointment_stage_id',
        'assigned_user_id',
        'curve_clinic_id',
        'curve_provider_id',
        'curve_operatory_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'calendar_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function allCalendarIds(): array
    {
        $ids = is_array($this->calendar_ids) ? $this->calendar_ids : [];
        if (!empty($this->calendar_id)) {
            $ids[] = (string) $this->calendar_id;
        }

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }
}