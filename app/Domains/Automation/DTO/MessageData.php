<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

final readonly class MessageData
{
    /**
     * `template` is the approved Meta template and its parameters; a send without one is refused.
     * `correlationId` is the caller's own id for this send, echoed on WhatsAppTemplateAccepted and
     * WhatsAppTemplateRefused so the caller can find its record again (the reminder log).
     */
    public function __construct(
        public string $to,
        public string $body,
        public ?string $templateKey = null,
        public ?int $therapistId = null,
        public ?int $userId = null,
        public ?WhatsAppTemplateMessage $template = null,
        public ?MessageContext $context = null,
        public ?string $correlationId = null,
    ) {}
}
