<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class ManageCancelResult
{
    /** Cancelled now, or it already was (cancel is idempotent, spec 13.6). */
    public const string CANCELLED = 'cancelled';

    /** The request was accepted meanwhile, or the cutoff passed: no cancel any more. */
    public const string NOT_ALLOWED = 'not_allowed';

    /** The request ran out before the patient cancelled it: it is expired, nothing was cancelled (spec 9.3). */
    public const string EXPIRED = 'expired';

    /** Unknown or expired link. */
    public const string GONE = 'gone';

    /** Who cancelled an appointment that was already cancelled: the patient or the clinic. */
    public const string BY_PATIENT = 'patient';

    public const string BY_CLINIC = 'clinic';

    public function __construct(
        public string $status,
        public bool $wasAlreadyCancelled = false,
        /** Set with $wasAlreadyCancelled for an appointment: BY_PATIENT or BY_CLINIC. */
        public ?string $cancelledBy = null,
    ) {}

    public function cancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }
}
