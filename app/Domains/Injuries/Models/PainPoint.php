<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PainPoint extends Model
{
    use HasFactory;

    protected $table = 'injury_pain_points';

    protected $fillable = [
        'injury_id',
        'x',
        'y',
        'severity',
    ];

    protected function casts(): array
    {
        return [
            'x' => 'decimal:4',
            'y' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }
}
