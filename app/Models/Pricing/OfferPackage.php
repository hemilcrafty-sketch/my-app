<?php

namespace App\Models\Pricing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OfferPackage extends Model
{
    use HasFactory;

    protected $table = 'offer_packages';

    protected $fillable = [
        'string_id',
        'plan_id',
        'validity',
        'gateway_sub_id',
        'amount',
        'trial_amount',
        'trial_days',
    ];

    protected $casts = [
        'validity' => 'integer',
        'amount' => 'float',
        'trial_amount' => 'float',
        'trial_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (OfferPackage $offerPackage) {
            if (empty($offerPackage->string_id)) {
                $offerPackage->string_id = 'offer_' . Str::lower(Str::random(10));
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }
}
