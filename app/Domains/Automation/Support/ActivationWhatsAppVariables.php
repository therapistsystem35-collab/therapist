<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Twilio activation templates use variable {{1}} as the full activation URL
 * (same pattern as login-ready WhatsApp). The message body or CTA button
 * should reference {{1}} directly — e.g. "Tap the link: {{1}}".
 */
final class ActivationWhatsAppVariables
{
    /**
     * @return array<string, string>
     */
    public static function fromActivationUrl(string $activationUrl): array
    {
        return ['1' => $activationUrl];
    }

    public static function activationTemplateSid(): string
    {
        return trim((string) config('services.twilio.whatsapp_activation_template'));
    }
}
