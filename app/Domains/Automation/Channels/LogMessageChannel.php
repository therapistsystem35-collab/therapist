<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use Illuminate\Support\Facades\Log;

/**
 * Writes messages to the "messages" log instead of sending them (spec 12.3.2), for staging while
 * WhatsApp templates are unapproved. Bound only when MESSAGE_CHANNEL=log, which
 * AutomationServiceProvider refuses in production.
 *
 * The log shows which message would go where: the masked recipient, the template and each variable's
 * position. It never shows what the message says about a person. In every environment each variable
 * is replaced by the redactor mask (OTP codes, patient and therapist names, dates), except a link,
 * which stays readable with its manage link token, phones and emails masked. A tester reads a booking
 * code from the real channel on a test number, not from this log.
 */
final class LogMessageChannel implements IMessageChannel
{
    public function send(MessageData $data): void
    {
        Log::channel('messages')->info('message.logged', [
            'to' => self::maskRecipient($data->to),
            'content_sid' => $data->contentSid,
            'template' => $data->template?->template->metaName(),
            'language' => $data->template?->language,
            'variables' => array_map(self::maskVariable(...), $data->variables),
            'parameter_count' => $data->template !== null ? count($data->template->bodyParameters) + count($data->template->buttonParameters) : null,
        ]);
    }

    /**
     * Only the last 3 digits survive, for example "*********456".
     */
    public static function maskRecipient(string $to): string
    {
        $digits = (string) preg_replace('/\D+/', '', $to);

        if (strlen($digits) <= 3) {
            return str_repeat('*', strlen($digits));
        }

        return str_repeat('*', strlen($digits) - 3).substr($digits, -3);
    }

    /**
     * A link stays readable (its secrets masked); any other value, a code or a name alike, is masked.
     */
    private static function maskVariable(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (is_string($value) && preg_match('#^https?://#i', trim($value)) === 1) {
            return LogRedactor::maskSensitiveSubstrings(trim($value));
        }

        return WhatsAppParameterRedactor::MASK;
    }
}
