<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppTemplateKey;

/**
 * The outbound_messages failed row of a send that never reached Meta, or that Meta throttled until
 * the job gave up. Carried on a throttle deferral so the job writes it once, when it finally gives
 * up. No number, parameter or token in it.
 */
final readonly class WhatsAppFailedSend
{
    /** A deferred send was dropped at its deadline (an expired code, a past appointment). */
    public const string DEFERRAL_EXPIRED = 'deferral_expired';

    /** The recipient is not a valid international number, so nothing was sent. */
    public const string INVALID_NUMBER = 'invalid_number';

    /** The message had no Meta template, so nothing was sent. */
    public const string NO_TEMPLATE = 'no_template';

    public function __construct(
        public string $templateKey,
        public ?int $therapistId,
        public ?int $userId,
        public ?string $errorCode,
        public string $provider,
        public ?MessageContext $context,
        public ?string $recipientHash,
    ) {}

    public static function fromMessage(MessageData $data, ?string $errorCode, ?string $recipientHash): self
    {
        return new self(
            templateKey: $data->templateKey
                ?? ($data->template !== null ? WhatsAppTemplateKey::fromMetaTemplate($data->template->template) : WhatsAppTemplateKey::OTHER),
            therapistId: $data->therapistId,
            userId: $data->userId,
            errorCode: $errorCode,
            provider: WhatsAppProvider::META,
            context: $data->context,
            recipientHash: $recipientHash,
        );
    }
}
