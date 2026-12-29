<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseImage extends Model
{
    use HasFactory;

    protected $table = 'exercises_image';

    protected $fillable = [
        'exercise_id',
        'image_url',
        'order_idx',
    ];

    protected function casts(): array
    {
        return [
            'order_idx' => 'integer',
        ];
    }

    /** @return BelongsTo<Exercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id');
    }
}
