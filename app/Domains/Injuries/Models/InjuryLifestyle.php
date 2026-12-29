<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InjuryLifestyle extends Model
{
    use HasFactory;

    protected $fillable = [
        'injury_id',
        'physical_activities_level',
        'work_type',
        'sleep_quality',
        'diet_quality',
        'smoking',
        'alcohol',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }
}
