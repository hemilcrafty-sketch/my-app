<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    use HasFactory;

    protected $table = 'promo_codes';

    protected $fillable = [
        'promo_code',
        'disc',
        'additional_days',
        'expiry_date',
        'disc_upto_inr',
        'min_cart_inr',
        'disc_upto_usd',
        'min_cart_usd',
        'status',
    ];

    protected $casts = [
        'disc' => 'float',
        'additional_days' => 'integer',
        'disc_upto_inr' => 'float',
        'min_cart_inr' => 'float',
        'disc_upto_usd' => 'float',
        'min_cart_usd' => 'float',
        'status' => 'boolean',
    ];
}
