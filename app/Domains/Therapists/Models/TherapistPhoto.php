<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A therapist's optional profile photo. The images live on the avatars disk; this row says one exists
 * and which version it is, so pages never ask the storage whether a file is there.
 */
class TherapistPhoto extends Model
{
    protected $table = 'therapist_photos';

    protected $fillable = [
        'therapist_id',
        'version',
    ];

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }
}
