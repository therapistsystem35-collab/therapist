<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Models;

use App\Domains\Exercises\Models\Exercise;
use Database\Factories\SessionExerciseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionExercise extends Model
{
    /** @use HasFactory<SessionExerciseFactory> */
    use HasFactory;

    protected static function newFactory(): SessionExerciseFactory
    {
        return SessionExerciseFactory::new();
    }

    protected $table = 'session_exercise';

    protected $fillable = [
        'session_id',
        'exercise_id',
        'reps',
        'sets',
        'weight',
        'duration_seconds',
        'eequipment',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'reps' => 'integer',
            'sets' => 'integer',
            'weight' => 'float',
            'duration_seconds' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'session_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id');
    }
}
