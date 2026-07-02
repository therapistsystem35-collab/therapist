<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Twilio activation templates use a call-to-action button URL like
 * https://example.com/activate/{{1}} — variable 1 must be the plain token only.
 */
final class ActivationWhatsAppVariables
{
    /**
     * @return array<string, string>
     */
    public static function fromActivationUrl(string $activationUrl): array
    {
        $token = str_contains($activationUrl, '/activate/')
            ? (string) last(explode('/activate/', $activationUrl))
            : $activationUrl;

        return ['1' => $token];
    }

    public static function activationTemplateSid(): string
    {
        return trim((string) config('services.twilio.whatsapp_activation_template'));
    }
}
