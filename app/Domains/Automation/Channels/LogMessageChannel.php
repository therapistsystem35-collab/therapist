<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use Illuminate\Support\Facades\Log;

/**
 * Writes messages to the "messages" log instead of sending them (spec 12.3.2).
 * For staging while WhatsApp templates are unapproved: testers read OTP codes
 * from storage/logs/messages-*.log. Bound only when MESSAGE_CHANNEL=log, which
 * AutomationServiceProvider refuses in production.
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
            // Defensive: never write variables in production, even if bound there. A manage link token is masked in any mode.
            'variables' => app()->isProduction() ? '[redacted]' : array_map(static fn (mixed $value): mixed => is_string($value) ? LogRedactor::maskManageLinkToken($value) : $value, $data->variables),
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
}
