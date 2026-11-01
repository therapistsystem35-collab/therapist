<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * The key the send budget and outbound_messages.recipient_hash use for a number: HMAC-SHA256 of the
 * E.164 number with APP_KEY. The same number always gives the same hash, and the number cannot be
 * read back from it without the key. Null for a value that is not a valid number.
 */
final class WhatsAppRecipientHash
{
    public function __construct(private readonly WhatsAppRecipientNumber $recipientNumber) {}

    public function of(?string $phone): ?string
    {
        $e164 = $this->recipientNumber->toE164($phone);

        return $e164 !== null ? self::fromE164($e164) : null;
    }

    public static function fromE164(string $e164): string
    {
        return hash_hmac('sha256', $e164, (string) config('app.key'));
    }
}
