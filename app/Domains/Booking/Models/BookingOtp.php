<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Users\Models\User;
use Database\Factories\BookingOtpFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone verification code for the public booking flow (spec 16.8, decision 6).
 *
 * Only `code_hash` is stored. `attempts` is bumped inside a transaction by the
 * OTP service (T4) so the "5 wrong attempts then invalidate" rule cannot be
 * raced. Cooldowns and send quotas are Redis rate limiters, not rows here.
 */
class BookingOtp extends Model
{
    /** @use HasFactory<BookingOtpFactory> */
    use HasFactory;

    protected static function newFactory(): BookingOtpFactory
    {
        return BookingOtpFactory::new();
    }

    protected $table = 'booking_otps';

    /** Spec 7.2.4: max 5 wrong attempts, then the code is invalidated. */
    public const int MAX_ATTEMPTS = 5;

    /** Spec 7.2.4: valid 5 minutes. */
    public const int TTL_MINUTES = 5;

    public $timestamps = false;

    protected $fillable = [
        'therapist_id',
        'phone_hash',
        'code_hash',
        'attempts',
        'expires_at',
        'verified_at',
        'invalidated_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'invalidated_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected $hidden = [
        'code_hash',
    ];

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /**
     * Still usable: not verified, not invalidated, not expired, attempts left.
     */
    public function isRedeemable(): bool
    {
        return $this->verified_at === null
            && $this->invalidated_at === null
            && $this->attempts < self::MAX_ATTEMPTS
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
