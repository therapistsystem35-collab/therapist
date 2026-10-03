<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class ManageCancelResult
{
    /** Cancelled now, or it already was (cancel is idempotent, spec 13.6). */
    public const string CANCELLED = 'cancelled';

    /** The request was accepted meanwhile, or the cutoff passed: no cancel any more. */
    public const string NOT_ALLOWED = 'not_allowed';

    /** Unknown or expired link. */
    public const string GONE = 'gone';

    public function __construct(public string $status, public bool $wasAlreadyCancelled = false) {}

    public function cancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }
}
