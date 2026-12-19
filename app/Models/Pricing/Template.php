<?php

namespace App\Models\Pricing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Template extends Model
{
    use HasFactory;

    protected $table = 'templates';

    protected $fillable = [
        'string_id',
        'name',
        'amount',
        'status',
    ];

    protected $casts = [
        'amount' => 'float',
        'status' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Template $template) {
            if (empty($template->string_id)) {
                $template->string_id = 'tpl_' . Str::lower(Str::random(10));
            }
        });
    }
}
