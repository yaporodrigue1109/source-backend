<?php

namespace Modules\UserManagement\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DriverForfaitSubscription extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'user_id',
        'plan',
        'category_ids',
        'per_day_amount',
        'days',
        'total_amount',
        'previous_expires_at',
        'starts_at',
        'expires_at',
    ];

    protected $casts = [
        'category_ids' => 'array',
        'per_day_amount' => 'float',
        'total_amount' => 'float',
        'days' => 'integer',
        'previous_expires_at' => 'datetime',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected static function newFactory()
    {
        return \Modules\UserManagement\Database\factories\DriverForfaitSubscriptionFactory::new();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
