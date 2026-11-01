<?php

declare(strict_types=1);

namespace App\Domains\Automation\Enums;

use App\Domains\Automation\DTO\MessageData;

/**
 * Urgent sends (a login code, a lockout notice) may use the reserved share of every window and
 * skip the per-number rules and the 95% pause. Everything else is standard.
 */
enum WhatsAppSendClass
{
    case Urgent;
    case Standard;

    public static function for(MessageData $data): self
    {
        return self::forTemplate($data->template?->template);
    }

    public static function forTemplate(?WhatsAppTemplate $template): self
    {
        return match ($template) {
            WhatsAppTemplate::VerificationCode, WhatsAppTemplate::AccountLocked => self::Urgent,
            default => self::Standard,
        };
    }

    public function queue(): string
    {
        return (string) config($this === self::Urgent ? 'whatsapp.queues.urgent' : 'whatsapp.queues.standard');
    }
}
