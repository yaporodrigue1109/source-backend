<?php

namespace Modules\UserManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DriverDetail extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'is_online',
        'availability_status',
        'partner_type',
        'partner_person_type',
        'partner_vehicle_count',
        'online',
        'offline',
        'online_time',
        'accepted',
        'completed',
        'start_driving',
        'on_driving_time',
        'idle_time',
        'service',
        'ride_count',
        'parcel_count',
        'service',
        'pricing_mode',
        'forfait_plan',
        'forfait_daily_amount',
        'forfait_categories',
        'forfait_started_at',
        'forfait_expires_at',
        'branding_enabled',
        'branding_months',
        'branding_monthly_amount',
        'branding_total_amount',
        'branding_started_at',
        'branding_expires_at',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'online_time' => 'double',
        'on_driving_time' => 'double',
        'idle_time' => 'double',
        'service' => 'array',
        'parcel_count' => 'integer',
        'ride_count' => 'integer',
        'forfait_daily_amount' => 'float',
        'forfait_categories' => 'array',
        'forfait_started_at' => 'datetime',
        'forfait_expires_at' => 'datetime',
        'branding_enabled' => 'boolean',
        'branding_months' => 'integer',
        'branding_monthly_amount' => 'float',
        'branding_total_amount' => 'float',
        'branding_started_at' => 'datetime',
        'branding_expires_at' => 'datetime',
        'partner_vehicle_count' => 'integer',
    ];

    protected static function newFactory()
    {
        return \Modules\UserManagement\Database\factories\DriverDetailFactory::new();
    }
}
