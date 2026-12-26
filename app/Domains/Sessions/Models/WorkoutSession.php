<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Models;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutSession extends Model
{
    /** @use HasFactory<\Database\Factories\WorkoutSessionFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\WorkoutSessionFactory
    {
        return \Database\Factories\WorkoutSessionFactory::new();
    }

    protected $fillable = [
        'injury_id',
        'therapist_id',
        'session_date',
        'pain_level_before',
        'pain_level_after',
        'progression_evaluation',
        'duration_minutes',
        'notes',
        'feedback',
        'treatment',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'pain_level_before' => 'integer',
            'pain_level_after' => 'integer',
            'duration_minutes' => 'integer',
            'progression_evaluation' => 'encrypted',
            'notes' => 'encrypted',
            'feedback' => 'encrypted',
            'treatment' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return HasMany<SessionDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(SessionDocument::class, 'session_id');
    }

    /** @return HasMany<SessionExercise, $this> */
    public function sessionExercises(): HasMany
    {
        return $this->hasMany(SessionExercise::class, 'session_id');
    }

    /** @return HasMany<FormEntry, $this> */
    public function formEntries(): HasMany
    {
        return $this->hasMany(FormEntry::class, 'session_id');
    }

    /** @return BelongsToMany<Exercise, $this> */
    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(
            Exercise::class,
            'session_exercise',
            'session_id',
            'exercise_id'
        )->withPivot([
            'reps',
            'sets',
            'weight',
            'duration_seconds',
            'eequipment',
            'notes',
        ])->withTimestamps();
    }
}
