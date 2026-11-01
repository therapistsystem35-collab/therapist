<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

use App\Domains\Automation\Enums\WhatsAppDeferralReason;

final readonly class WhatsAppSendDecision
{
    private function __construct(
        public bool $allowed,
        public ?WhatsAppDeferralReason $reason = null,
        public int $retryAfterSeconds = 0,
    ) {}

    public static function allow(): self
    {
        return new self(true);
    }

    public static function defer(WhatsAppDeferralReason $reason, int $retryAfterSeconds): self
    {
        return new self(false, $reason, max(1, $retryAfterSeconds));
    }
}
