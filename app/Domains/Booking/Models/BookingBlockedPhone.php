<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One phone blocked from online booking, keyed on the same `phone_hash` as strikes. Only the platform
 * admin adds or removes rows. `therapist_id` null blocks the number for every therapist. `phone` is the
 * number, encrypted at rest, for the admin page; older rows keep only `phone_hint`.
 */
class BookingBlockedPhone extends Model
{
    protected $table = 'booking_blocked_phones';

    public $timestamps = false;

    protected $fillable = [
        'therapist_id',
        'phone_hash',
        'phone_hint',
        'phone',
        'reason',
        'blocked_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'phone' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<User, $this> */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }
}
