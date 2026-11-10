<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * The Meta account_activation template takes the bare activation token as button 0. The template
 * button prefixes /activate/.
 */
final class ActivationWhatsAppVariables
{
    public static function metaMessage(string $token): WhatsAppTemplateMessage
    {
        return new WhatsAppTemplateMessage(WhatsAppTemplate::AccountActivation, buttonParameters: [0 => $token]);
    }
}
