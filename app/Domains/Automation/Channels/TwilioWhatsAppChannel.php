<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use Twilio\Exceptions\TwilioException;
use Twilio\Rest\Client;

final class TwilioWhatsAppChannel implements IMessageChannel
{
    /**
     * @param  Client|object|null  $client  Pass a real Client in production.
     *                                      An object with a `messages->create()` method
     *                                      can be injected in tests.
     */
    public function __construct(
        private readonly mixed $client = null,
        private readonly ?IOutboundMessageRepository $outbound = null,
    ) {}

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

            $options = [
                'from' => $fromWhatsapp,
                'contentSid' => $contentSid,
                'contentVariables' => json_encode($variables, JSON_THROW_ON_ERROR),
            ];

            if ((bool) config('services.twilio.status_callback_enabled', false)) {
                $options['statusCallback'] = route('webhooks.twilio.status');
            }

            $message = $this->resolveClient()->messages->create($toWhatsapp, $options);

            $this->logAccepted($data, $contentSid, $message);
        } catch (TwilioException $raw) {
            // Twilio may echo the content variables (an OTP code, a name). Only a redacted copy goes
            // on: to system_errors, the log, and up to the caller as the previous exception.
            $secrets = [...array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', array_values($variables)), ...WhatsAppParameterRedactor::parametersOf($data)];
            $e = new TwilioException(WhatsAppParameterRedactor::redact($raw->getMessage(), $secrets), (int) $raw->getCode());

            $this->logFailedSend($data, $contentSid ?? '', $e);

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
     * Logging is best effort: a logging error is reported and swallowed so the
     * message that already went out is never failed or retried because of it.
     */
    private function logAccepted(MessageData $data, string $contentSid, mixed $message): void
    {
        try {
            $this->outboundRepository()->recordAccepted(
                is_object($message) && isset($message->sid) ? (string) $message->sid : null,
                $data->templateKey ?? WhatsAppTemplateKey::fromContentSid($contentSid),
                $data->therapistId,
                $data->userId,
                is_object($message) && isset($message->status) ? (string) $message->status : 'sent',
                'twilio',
                null,
                $this->recipientHash($data),
            );
        } catch (\Throwable $loggingError) {
            $this->reportLoggingError($loggingError);
        }
    }

    private function logFailedSend(MessageData $data, string $contentSid, TwilioException $exception): void
    {
        try {
            $this->outboundRepository()->recordFailedSend(
                $data->templateKey ?? WhatsAppTemplateKey::fromContentSid($contentSid),
                $data->therapistId,
                $data->userId,
                (string) $exception->getCode(),
                'twilio',
                null,
                $this->recipientHash($data),
            );
        } catch (\Throwable $loggingError) {
            $this->reportLoggingError($loggingError);
        }
    }

    private function recipientHash(MessageData $data): ?string
    {
        return app(WhatsAppRecipientHash::class)->of($data->to);
    }

    private function outboundRepository(): IOutboundMessageRepository
    {
        return $this->outbound ?? app(IOutboundMessageRepository::class);
    }

    private function reportLoggingError(\Throwable $error): void
    {
        try {
            SystemErrorReporter::report('whatsapp.outbound_log_failed', 'warning', [
                'exception_class' => $error::class,
                'message' => LogRedactor::maskSensitiveSubstrings($error->getMessage()),
            ], $error);
        } catch (\Throwable) {
            // Reporting must never throw.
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
     * Prefer the injected / container singleton client. Fallback constructs once
     * only when resolved outside the container (legacy tests).
     *
     * @return Client|object
     */
    private function resolveClient(): object
    {
        if ($this->client !== null) {
            return $this->client;
        }

        return app(Client::class);
    }
}
