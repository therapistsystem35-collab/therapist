<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use Illuminate\Support\Facades\Log;

/**
 * Writes messages to the dedicated messages log instead of sending them.
 * Bound only when MESSAGE_CHANNEL=log, which is refused in production.
 */
final class LogMessageChannel implements IMessageChannel
{
    public function send(MessageData $data): void
    {
        Log::channel('messages')->info('message.logged', [
            'to' => self::maskRecipient($data->to),
            'template_key' => $data->templateKey,
            'template' => $data->template?->template->metaName(),
            'language' => $data->template?->language,
            'body_parameters' => array_map(self::maskVariable(...), $data->template?->bodyParameters ?? []),
            'button_parameters' => array_map(self::maskVariable(...), $data->template?->buttonParameters ?? []),
            'parameter_count' => $data->template !== null
                ? count($data->template->bodyParameters) + count($data->template->buttonParameters)
                : null,
            'correlation_id' => $data->correlationId,
        ]);
    }

    public static function maskRecipient(string $to): string
    {
        $digits = (string) preg_replace('/\D+/', '', $to);

        if (strlen($digits) <= 3) {
            return str_repeat('*', strlen($digits));
        }

        return str_repeat('*', strlen($digits) - 3).substr($digits, -3);
    }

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
