<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use Twilio\Exceptions\TwilioException;
use Twilio\Rest\Client;

final class TwilioWhatsAppChannel implements IMessageChannel
{
    /**
     * @param  Client|object|null  $client  Pass a real Client in production.
     *                                      An object with a `messages->create()` method
     *                                      can be injected in tests.
     */
    public function __construct(private readonly mixed $client = null) {}

    public function send(MessageData $data): void
    {
        $toWhatsapp = str_starts_with($data->to, 'whatsapp:') ? $data->to : 'whatsapp:'.$data->to;

        $fromWhatsapp = (string) config('services.twilio.whatsapp_from');
        if (! str_starts_with($fromWhatsapp, 'whatsapp:')) {
            $fromWhatsapp = 'whatsapp:'.$fromWhatsapp;
        }

        $fromDigits = preg_replace('/\D+/', '', $fromWhatsapp) ?? '';

        if ($fromDigits === '' || $fromDigits === '14155238886') {
            throw new MessageDeliveryException(
                'WhatsApp delivery failed: set TWILIO_WHATSAPP_FROM to the approved WhatsApp Business number. The Twilio sandbox sender cannot send Content Templates (error 21655).',
            );
        }

        $variables = $data->variables !== [] ? $data->variables : $this->resolveVariablesFromBody($data->body);

        try {
            $contentSid = trim($data->contentSid ?? (string) config('services.twilio.whatsapp_activation_template'));

            if ($contentSid === '') {
                throw new MessageDeliveryException(
                    'WhatsApp delivery failed: content template SID is not configured.',
                );
            }

            $this->resolveClient()->messages->create($toWhatsapp, [
                'from' => $fromWhatsapp,
                'contentSid' => $contentSid,
                'contentVariables' => json_encode($variables, JSON_THROW_ON_ERROR),
            ]);
        } catch (TwilioException $raw) {
            // Twilio may echo the content variables (an OTP code, a name). Only a redacted copy goes
            // on: to system_errors, the log, and up to the caller as the previous exception.
            $secrets = [...array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', array_values($variables)), ...WhatsAppParameterRedactor::parametersOf($data)];
            $e = new TwilioException(WhatsAppParameterRedactor::redact($raw->getMessage(), $secrets), (int) $raw->getCode());

            try {
                SystemErrorReporter::report('whatsapp.send_failed', 'error', [
                    'exception_class' => $raw::class,
                    'message' => $e->getMessage(),
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ], $e);
            } catch (\Throwable) {
                // Logging must never mask the original delivery failure.
            }

            throw new MessageDeliveryException(
                'WhatsApp delivery failed: '.$e->getMessage(),
                (int) $e->getCode(),
                $e,
            );
        } catch (\JsonException $e) {
            throw new MessageDeliveryException(
                'WhatsApp delivery failed: invalid content variables',
                0,
                $e,
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function resolveVariablesFromBody(string $body): array
    {
        if (preg_match('/https?:\/\/\S+/', $body, $matches) !== 1) {
            return [];
        }

        return ['1' => rtrim($matches[0], '.')];
    }

    /**
     * @return Client|object
     */
    private function resolveClient(): object
    {
        return $this->client ?? new Client(
            (string) config('services.twilio.sid'),
            (string) config('services.twilio.token'),
        );
    }
}
