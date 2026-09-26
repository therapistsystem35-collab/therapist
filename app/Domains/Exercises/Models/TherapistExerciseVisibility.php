<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-therapist override of a default-library exercise's visibility.
 * Rows exist only where the therapist deviates from their library mode.
 */
class TherapistExerciseVisibility extends Model
{
    protected $table = 'therapist_exercise_visibility';

    protected $fillable = [
        'therapist_user_id',
        'exercise_id',
        'is_visible',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_user_id');
    }

    /**
     * @return BelongsTo<Exercise, $this>
     */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id');
    }
}
