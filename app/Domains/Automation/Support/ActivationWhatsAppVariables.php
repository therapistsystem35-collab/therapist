<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Twilio activation templates use variable {{1}} as the bare activation token.
 * The template button prefixes the /activate/ path itself.
 */
final class ActivationWhatsAppVariables
{
    /**
     * @return array<string, string>
     */
    public static function fromToken(string $token): array
    {
        return ['1' => $token];
    }

    public static function activationTemplateSid(): string
    {
        return trim((string) config('services.twilio.whatsapp_activation_template'));
    }
}
