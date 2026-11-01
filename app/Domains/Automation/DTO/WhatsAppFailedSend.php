<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

/**
 * The outbound_messages failed row a throttled send would have written. Carried on the deferral
 * so the job writes it once, when it finally gives up. No number, parameter or token in it.
 */
final readonly class WhatsAppFailedSend
{
    public function __construct(
        public string $templateKey,
        public ?int $therapistId,
        public ?int $userId,
        public ?string $errorCode,
        public string $provider,
        public ?MessageContext $context,
        public ?string $recipientHash,
    ) {}
}
