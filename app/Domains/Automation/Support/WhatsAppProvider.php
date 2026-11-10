<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * The `provider` value on a logged WhatsApp message. Every send goes through Meta; TWILIO only
 * labels rows logged before Twilio was removed, which are kept as they are.
 */
final class WhatsAppProvider
{
    public const string TWILIO = 'twilio';

    public const string META = 'meta';
}
