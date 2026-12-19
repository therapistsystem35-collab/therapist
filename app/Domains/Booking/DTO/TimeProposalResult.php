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

    /** The request already sent its allowed number of proposal messages. */
    public const string LIMIT_REACHED = 'limit_reached';

    /** The clinic is closed to online bookings (subscription lockout). */
    public const string CLOSED = 'closed';

    /** The proposed time was taken before its message went out; nothing was sent. */
    public const string NOT_SENT = 'not_sent';

    public const string SENT = 'sent';

    public const string SLOT_UNAVAILABLE = 'slot_unavailable';

    /** A returning patient, a blocked number, or a request only an accept with a file choice can book. */
    public const string NOT_ALLOWED = 'not_allowed';

    public function __construct(
        public string $status,
        public string $message = '',
    ) {}

    public function ok(): bool
    {
        return in_array($this->status, [self::PROPOSED, self::SENT, self::WITHDRAWN, self::CONFIRMED, self::DECLINED], true);
    }
}
