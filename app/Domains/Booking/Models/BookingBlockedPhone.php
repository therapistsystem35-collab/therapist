<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One phone a therapist blocked from online booking (v1.8), keyed on the same `phone_hash` as strikes.
 * Only the hash is stored, plus the last three digits as a label for the Booking tab list.
 */
class BookingBlockedPhone extends Model
{
    protected $table = 'booking_blocked_phones';

    public $timestamps = false;

    protected $fillable = [
        'therapist_id',
        'phone_hash',
        'phone_hint',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }
}
