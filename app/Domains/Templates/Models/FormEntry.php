<?php

namespace App\Domains\Templates\Models;

use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'injury_id',
    ];

    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(FormAnswer::class);
    }
}
