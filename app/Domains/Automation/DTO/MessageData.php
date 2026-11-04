<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

final readonly class MessageData
{
    /**
     * `variables` and `contentSid` are the Twilio Content Template send. `template` is the Meta
     * send. Callers set both until Twilio is removed, and the bound channel reads its own.
     * `correlationId` is the caller's own id for this send, echoed on WhatsAppTemplateAccepted and
     * WhatsAppTemplateRefused so the caller can find its record again (the reminder log).
     */
    public function __construct(
        public string $to,
        public string $body,
        public array $variables = [],
        public ?string $contentSid = null,
        public ?string $templateKey = null,
        public ?int $therapistId = null,
        public ?int $userId = null,
        public ?WhatsAppTemplateMessage $template = null,
        public ?MessageContext $context = null,
        public ?string $correlationId = null,
    ) {}
}
