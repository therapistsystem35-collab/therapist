<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;

final class ApplyTwilioStatusCallbackAction
{
    public function __construct(
        private readonly IOutboundMessageRepository $messages,
    ) {}

    /** @param  array<string, mixed>  $payload  Twilio status callback form fields. */
    public function execute(array $payload): bool
    {
        $sid = trim((string) ($payload['MessageSid'] ?? $payload['SmsSid'] ?? ''));
        $status = trim((string) ($payload['MessageStatus'] ?? $payload['SmsStatus'] ?? ''));

        if ($sid === '' || $status === '') {
            return false;
        }

        $error = isset($payload['ErrorCode']) && $payload['ErrorCode'] !== '' ? (string) $payload['ErrorCode'] : null;

        return $this->messages->applyReceipt($sid, $status, $error);
    }
}
