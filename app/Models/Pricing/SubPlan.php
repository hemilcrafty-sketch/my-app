<?php

namespace App\Models\Pricing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SubPlan extends Model
{
    use HasFactory;

    protected $table = 'sub_plans';

    protected $fillable = [
        'string_id',
        'plan_id',
        'validity',
        'gateway_sub_id',
        'amount',
    ];

    protected $casts = [
        'validity' => 'integer',
        'amount' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(function (SubPlan $subPlan) {
            if (empty($subPlan->string_id)) {
                $subPlan->string_id = 'sub_' . Str::lower(Str::random(10));
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }
}
