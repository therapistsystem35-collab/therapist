<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

/**
 * What came of proposing, withdrawing or answering a time.
 */
final readonly class TimeProposalResult
{
    public const string PROPOSED = 'proposed';

    public const string WITHDRAWN = 'withdrawn';

    public const string CONFIRMED = 'confirmed';

    public const string DECLINED = 'declined';

    public const string EXPIRED = 'expired';

    /** Answered, withdrawn or closed meanwhile. */
    public const string ALREADY_HANDLED = 'already_handled';

    public const string ALREADY_PROPOSED = 'already_proposed';

    public const string SLOT_UNAVAILABLE = 'slot_unavailable';

    /** A returning patient, a blocked number, or a request only an accept with a file choice can book. */
    public const string NOT_ALLOWED = 'not_allowed';

    public function __construct(
        public string $status,
        public string $message = '',
    ) {}

    public function ok(): bool
    {
        return in_array($this->status, [self::PROPOSED, self::WITHDRAWN, self::CONFIRMED, self::DECLINED], true);
    }
}
