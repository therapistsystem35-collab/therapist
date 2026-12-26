<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Models;

use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Database\Factories\ExerciseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Exercise extends Model
{
    use HasFactory;

    protected static function newFactory(): ExerciseFactory
    {
        return ExerciseFactory::new();
    }

    protected $table = 'exercise';

    protected $fillable = [
        'source_exercise_id',
        'user_id',
        'name',
        'desc',
        'instructions',
        'video_url',
        'target_munscle',
        'body_area',
        'difficulety_klevel',
        'equipment_needed',
        'is_active',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_exercise_id' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function createrUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<ExerciseImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ExerciseImage::class, 'exercise_id');
    }

    /** @return HasMany<ExerciseDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ExerciseDocument::class, 'exercise_id');
    }

    /**
     * Newest image attachment used as the library card cover.
     * Non-images (PDF/DOC) are excluded so cards fall back to the demo placeholder.
     *
     * @return HasOne<ExerciseDocument, $this>
     */
    public function coverImageDocument(): HasOne
    {
        $imageExtensions = ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS;

        return $this->hasOne(ExerciseDocument::class, 'exercise_id')
            ->ofMany(
                ['id' => 'max'],
                static function ($query) use ($imageExtensions): void {
                    $query->where(function ($inner) use ($imageExtensions): void {
                        foreach ($imageExtensions as $extension) {
                            $inner->orWhereRaw('LOWER(file_type) = ?', [$extension]);
                        }
                    });
                },
            );
    }

    /** @return HasMany<SessionExercise, $this> */
    public function sessionExercises(): HasMany
    {
        return $this->hasMany(SessionExercise::class, 'exercise_id');
    }

    /**
     * @return HasMany<TherapistExercisePin, $this>
     */
    public function pins(): HasMany
    {
        return $this->hasMany(TherapistExercisePin::class, 'exercise_id');
    }

    /**
     * @return HasMany<TherapistExerciseVisibility, $this>
     */
    public function visibilityOverrides(): HasMany
    {
        return $this->hasMany(TherapistExerciseVisibility::class, 'exercise_id');
    }

    /** @return BelongsToMany<WorkoutSession, $this> */
    public function sessions(): BelongsToMany
    {
        return $this->belongsToMany(
            WorkoutSession::class,
            'session_exercise',
            'exercise_id',
            'session_id'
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
