<?php

namespace Modules\Gateways\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Gateways\Traits\HasUuid;

class PaymentOrder extends Model
{
    use HasFactory, HasUuid;

    protected $table = 'payment_orders';

    protected $fillable = [
        'id',
        'user_id',
        'payment_method',
        'amount',
        'currency',
        'payment_number',
        'provider_order_id',
        'provider_session_id',
        'reference',
        'status',
        'launch_url',
        'error_code',
        'error_message',
        'request_payload',
        'response_payload',
        'webhook_payload',
        'credited_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'webhook_payload' => 'array',
        'credited_at' => 'datetime',
    ];
}
