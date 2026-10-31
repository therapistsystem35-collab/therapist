<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * Twilio activation templates use variable {{1}} as the bare activation token, and the Meta
 * account_activation template uses it as button 0. The template button prefixes /activate/.
 */
final class ActivationWhatsAppVariables
{
    public static function metaMessage(string $token): WhatsAppTemplateMessage
    {
        return new WhatsAppTemplateMessage(WhatsAppTemplate::AccountActivation, buttonParameters: [0 => $token]);
    }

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
