<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class VerifyBookingOtpResult
{
    public const string VERIFIED = 'verified';

    public const string WRONG_CODE = 'wrong_code';

    public const string EXPIRED_OR_MISSING = 'expired_or_missing';

    public const string LOCKED = 'locked';

    /** The phone reached `otp_wrong_per_phone_per_hour` wrong codes across all its codes: no code is looked at until the hour passes. */
    public const string TOO_MANY = 'too_many';

    public function __construct(
        public string $status,
        public int $attemptsLeft = 0,
        /**
         * VERIFIED only: why the proved phone cannot book here now, as CreateBookingRequestResult::BLOCKED,
         * ::PENDING_LIMIT or ::UPCOMING_LIMIT, or null when it may go on.
         */
        public ?string $refusal = null,
    ) {}

    public function isVerified(): bool
    {
        return $this->status === self::VERIFIED;
    }
}
