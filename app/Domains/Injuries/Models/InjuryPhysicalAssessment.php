<?php

namespace App\Domains\Injuries\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InjuryPhysicalAssessment extends Model
{
    use HasFactory;

    protected $fillable = [
        'injury_id',
        'pain_level',
        'mobility_limitation',
        'range_of_motion',
        'strength_level',
        'balance',
        'posture',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'pain_level' => 'integer',
            'notes' => 'encrypted',
            'mobility_limitation' => 'encrypted',
            'range_of_motion' => 'encrypted',
            'strength_level' => 'encrypted',
            'balance' => 'encrypted',
            'posture' => 'encrypted',
        ];
    }

    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }
}
