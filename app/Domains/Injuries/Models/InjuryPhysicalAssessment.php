<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InjuryPhysicalAssessment extends Model
{
    /** @use HasFactory<\Database\Factories\InjuryPhysicalAssessmentFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\InjuryPhysicalAssessmentFactory
    {
        return \Database\Factories\InjuryPhysicalAssessmentFactory::new();
    }

    protected $fillable = [
        'injury_id',
        'pain_level',
        'inspection',
        'palpation',
        'rom_data',
        'strength_data',
        'medications_for_problem',
        'functional_limitations',
        'sensory_motor_reflexes',
        'ergo_gait',
    ];

    protected function casts(): array
    {
        return [
            'pain_level' => 'integer',
            'inspection' => 'encrypted',
            'palpation' => 'encrypted',
            'rom_data' => 'array',
            'strength_data' => 'array',
            'medications_for_problem' => 'encrypted',
            'functional_limitations' => 'encrypted',
            'sensory_motor_reflexes' => 'encrypted',
            'ergo_gait' => 'encrypted',
        ];
    }

    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    public function isFilled(): bool
    {
        return ! blank($this->inspection)
            || ! blank($this->palpation)
            || ! blank($this->rom_data)
            || ! blank($this->strength_data)
            || $this->pain_level !== null
            || ! blank($this->medications_for_problem)
            || ! blank($this->functional_limitations)
            || ! blank($this->sensory_motor_reflexes)
            || ! blank($this->ergo_gait);
    }
}
