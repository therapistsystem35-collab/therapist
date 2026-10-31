<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * WHATSAPP_PROVIDER: "twilio" (default and rollback) or "meta". Read per call so a config change
 * applies without a new container.
 */
final class WhatsAppProvider
{
    public const string TWILIO = 'twilio';

    public const string META = 'meta';

    public static function current(): string
    {
        return strtolower(trim((string) config('services.whatsapp_provider', self::TWILIO)));
    }

    public static function isMeta(): bool
    {
        return self::current() === self::META;
    }

    public static function isKnown(string $provider): bool
    {
        return in_array($provider, [self::TWILIO, self::META], true);
    }
}
