<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InjuryPsychological extends Model
{
    use HasFactory;

    protected $table = 'injury_psychological';

    protected $fillable = [
        'injury_id',
        'stress_level',
        'motivation_level',
        'mental_barriers',
        'compliance_level',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'stress_level' => 'integer',
            'motivation_level' => 'integer',
            'notes' => 'encrypted',
            'mental_barriers' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }
}
