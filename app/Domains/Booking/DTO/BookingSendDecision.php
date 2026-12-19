<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

/**
 * What the booking send guard says about one patient WhatsApp: send it now, hold it for a while, or never send it.
 * A hold and a suppression carry the reason written to the WhatsApp log (outbound_messages.error_code).
 */
final readonly class BookingSendDecision
{
    public const string HELD_PHONE_CAP = 'held_phone_cap';

    public const string HELD_THERAPIST_CAP = 'held_therapist_cap';

    public const string HELD_RATE = 'held_rate';

    public const string SUPPRESSED_DUPLICATE = 'suppressed_duplicate';

    public const string SUPPRESSED_PERMANENT_FAILURE = 'suppressed_permanent_failure';

    public const string SUPPRESSED_CHANGED_BACK = 'suppressed_changed_back';

    public const string SUPPRESSED_HOLD_EXPIRED = 'suppressed_hold_expired';

    private function __construct(
        public string $outcome,
        public ?string $reason,
        public int $retryAfterSeconds,
    ) {}

    public static function send(): self
    {
        return new self('send', null, 0);
    }

    public static function hold(string $reason, int $retryAfterSeconds): self
    {
        return new self('hold', $reason, max(1, $retryAfterSeconds));
    }

    public static function suppress(string $reason): self
    {
        return new self('suppress', $reason, 0);
    }

    public function isSend(): bool
    {
        return $this->outcome === 'send';
    }

    public function isHold(): bool
    {
        return $this->outcome === 'hold';
    }

    public function isSuppressed(): bool
    {
        return $this->outcome === 'suppress';
    }
}
