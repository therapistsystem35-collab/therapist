<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

final readonly class MessageData
{
    /**
     * `variables` and `contentSid` are the Twilio Content Template send. `template` is the Meta
     * send. Callers set both until Twilio is removed, and the bound channel reads its own.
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
    ) {}
}
