<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Models;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Enums\ExerciseSide;
use Database\Factories\SessionExerciseFactory;
use Illuminate\Database\Eloquent\Builder;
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
        'times_per_day',
        'days_per_week',
        'side',
        'eequipment',
        'notes',
        'is_homework',
    ];

    /** The public play link's key; never serialized with the row. */
    protected $hidden = [
        'share_token',
    ];

    protected function casts(): array
    {
        return [
            'reps' => 'integer',
            'sets' => 'integer',
            'weight' => 'float',
            'duration_seconds' => 'integer',
            'times_per_day' => 'integer',
            'days_per_week' => 'integer',
            'side' => ExerciseSide::class,
            'is_homework' => 'boolean',
        ];
    }

    /**
     * Only the exercises the patient does at home: the patient portal shows these and nothing else.
     *
     * @param  Builder<SessionExercise>  $query
     */
    public function scopeHomework(Builder $query): void
    {
        $query->where('is_homework', true);
    }

    /**
     * "2 times a day, 5 days a week" or "Each side"; empty when nothing is set.
     *
     * @return list<string>
     */
    public function frequencyParts(): array
    {
        $frequency = array_filter([
            $this->times_per_day !== null ? $this->times_per_day.($this->times_per_day === 1 ? ' time a day' : ' times a day') : null,
            $this->days_per_week !== null ? $this->days_per_week.($this->days_per_week === 1 ? ' day a week' : ' days a week') : null,
        ]);

        return array_values(array_filter([
            $frequency === [] ? null : implode(', ', $frequency),
            $this->side?->label(),
        ]));
    }

    /** @return BelongsTo<WorkoutSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'session_id');
    }

    /** @return BelongsTo<Exercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id');
    }
}
