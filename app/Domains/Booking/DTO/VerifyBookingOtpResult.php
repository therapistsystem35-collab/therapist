<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class VerifyBookingOtpResult
{
    public const string VERIFIED = 'verified';

    public const string WRONG_CODE = 'wrong_code';

    public const string EXPIRED_OR_MISSING = 'expired_or_missing';

    public const string LOCKED = 'locked';

    public function __construct(
        public string $status,
        public int $attemptsLeft = 0,
    ) {}

    public function isVerified(): bool
    {
        return $this->status === self::VERIFIED;
    }
}
