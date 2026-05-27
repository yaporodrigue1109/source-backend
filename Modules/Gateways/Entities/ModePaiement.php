<?php

namespace Modules\Gateways\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Gateways\Traits\HasUuid;

class ModePaiement extends Model
{
    use HasFactory, HasUuid;

    protected $table = 'mode_paiement';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id_mode_paiement',
        'lib_mode_paiement',
        'code_mode_paiement',
        'logo_mode_paiement',
        'flag_mode_paiement',
    ];

    protected $casts = [
        'flag_mode_paiement' => 'integer',
    ];
}
