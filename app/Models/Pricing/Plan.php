<?php

namespace App\Models\Pricing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory;

    protected $table = 'plans';

    protected $fillable = [
        'name',
    ];

    public function subPlans(): HasMany
    {
        return $this->hasMany(SubPlan::class, 'plan_id');
    }

    public function offerPackages(): HasMany
    {
        return $this->hasMany(OfferPackage::class, 'plan_id');
    }
}
