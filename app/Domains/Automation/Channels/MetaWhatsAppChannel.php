<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppFailedSend;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Events\WhatsAppTemplateAccepted;
use App\Domains\Automation\Events\WhatsAppTemplateRefused;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Clients\IMetaWhatsAppClient;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Sends through the Meta WhatsApp Cloud API: approved templates by name and language, with body
 * and URL button parameters. The only WhatsApp provider. Accepted and failed sends go to
 * outbound_messages, the one log every message type is read from. A throttle
 * code (MetaWhatsAppApiException::THROTTLE_CODES) writes no failed row: GuardedMessageChannel
 * defers the send, and the job writes one row only if it finally gives up. A send with a correlation
 * id also raises WhatsAppTemplateAccepted or WhatsAppTemplateRefused, inside the same best effort
 * guard, so a listener error never makes the caller retry.
 */
final class MetaWhatsAppChannel implements IMessageChannel
{
    public function __construct(
        private readonly IMetaWhatsAppClient $client,
        private readonly IOutboundMessageRepository $messages,
        private readonly WhatsAppVariableSanitizer $sanitizer,
        private readonly WhatsAppRecipientNumber $recipientNumber,
    ) {}

    public function send(MessageData $data): void
    {
        $e164 = $this->recipientNumber->toE164($data->to);
        $message = $data->template;

        // Refused before any call to Meta: still one failed row, so the log shows the attempt.
        if ($message === null || $e164 === null) {
            $code = $message === null ? WhatsAppFailedSend::NO_TEMPLATE : WhatsAppFailedSend::INVALID_NUMBER;
            $failed = WhatsAppFailedSend::fromMessage($data, $code, $e164 !== null ? WhatsAppRecipientHash::fromE164($e164) : null);

            $this->record(fn () => $this->messages->recordFailedSend(
                $failed->templateKey,
                $failed->therapistId,
                $failed->userId,
                $failed->errorCode,
                $failed->provider,
                $failed->context,
                $failed->recipientHash,
            ));

            throw new MessageDeliveryException($message === null
                ? 'WhatsApp delivery failed: Meta template is not set for this message.'
                : ($this->recipientNumber->isLandline($data->to)
                    ? 'WhatsApp delivery failed: recipient '.LogRedactor::maskPhone($data->to).' number format is valid but cannot receive WhatsApp (landline).'
                    : 'WhatsApp delivery failed: recipient '.LogRedactor::maskPhone($data->to).' is not a valid international number.'));
        }

        $templateKey = $data->templateKey ?? WhatsAppTemplateKey::fromMetaTemplate($message->template);
        $recipientHash = WhatsAppRecipientHash::fromE164($e164);

        // Sanitized once here, so the payload and the WhatsAppTemplateAccepted event carry the same values.
        $body = $message->bodyParameters !== []
            ? array_values($this->sanitizer->sanitize(array_values($message->bodyParameters)))
            : [];

        try {
            $wamid = $this->client->sendTemplate($this->payload(ltrim($e164, '+'), $message, $body));
        } catch (MetaWhatsAppApiException $raw) {
            // Graph may echo the parameters it was sent (an OTP code, a name). Only a redacted copy
            // goes on: to system_errors, the log, and up to the job as the previous exception.
            $e = $raw->withMessage(WhatsAppParameterRedactor::redact($raw->getMessage(), WhatsAppParameterRedactor::parametersOf($data)));

            if ($e->isThrottle()) {
                try {
                    Log::info('whatsapp.send_throttled', [
                        'provider' => 'meta',
                        'template' => $message->template->metaName(),
                        'graph_code' => $e->graphCode,
                    ]);
                } catch (\Throwable) {
                    // Logging must never mask the throttle.
                }

                throw new MessageDeliveryException('WhatsApp delivery throttled: '.$e->getMessage(), (int) $e->getCode(), $e);
            }

            $this->record(fn () => $this->messages->recordFailedSend(
                $templateKey,
                $data->therapistId,
                $data->userId,
                $e->graphCode !== null ? (string) $e->graphCode : null,
                WhatsAppProvider::META,
                $data->context,
                $recipientHash,
            ));

            if ($data->correlationId !== null) {
                $this->record(fn () => WhatsAppTemplateRefused::dispatch(
                    $data->correlationId,
                    $message->template->metaName(),
                    $e->graphCode,
                    $e->graphSubcode,
                    $e->getMessage(),
                    $e->traceId,
                    $e->httpStatus,
                    CarbonImmutable::now(),
                ));
            }

            try {
                SystemErrorReporter::report('whatsapp.send_failed', 'error', [
                    'provider' => 'meta',
                    'template' => $message->template->metaName(),
                    'graph_code' => $e->graphCode,
                    'exception_class' => $e::class,
                    'message' => $e->getMessage(),
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ], $e);
            } catch (\Throwable) {
                // Logging must never mask the original delivery failure.
            }

            throw new MessageDeliveryException('WhatsApp delivery failed: '.$e->getMessage(), (int) $e->getCode(), $e);
        }

        // The message is out. A failure to record it must not throw, or the caller would retry
        // and the patient would get it twice.
        $this->record(fn () => $this->messages->recordAccepted(
            $wamid,
            $templateKey,
            $data->therapistId,
            $data->userId,
            'accepted',
            WhatsAppProvider::META,
            $data->context,
            $recipientHash,
        ));

        if ($data->correlationId !== null) {
            $this->record(fn () => WhatsAppTemplateAccepted::dispatch(
                $data->correlationId,
                $wamid,
                $message->template->metaName(),
                $message->language,
                $body,
                CarbonImmutable::now(),
            ));
        }
    }

    /**
     * Logging is best effort: a logging error is reported and swallowed, so it never changes
     * what the send did.
     */
    private function record(callable $write): void
    {
        try {
            $write();
        } catch (\Throwable $e) {
            try {
                SystemErrorReporter::report('whatsapp.outbound_log_failed', 'warning', [
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }
        }
    }

    /**
     * @param  list<string>  $body  the sanitized body parameters
     * @return array<string, mixed>
     */
    private function payload(string $toDigits, WhatsAppTemplateMessage $message, array $body): array
    {
        $components = [];

        if ($body !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    static fn (string $text): array => ['type' => 'text', 'text' => $text],
                    $body,
                ),
            ];
        }

        $buttons = $message->buttonParameters;
        ksort($buttons);

        foreach ($buttons as $index => $suffix) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => (string) $index,
                'parameters' => [['type' => 'text', 'text' => trim($suffix)]],
            ];
        }

        $template = [
            'name' => $message->template->metaName(),
            'language' => ['code' => $message->language],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $toDigits,
            'type' => 'template',
            'template' => $template,
        ];
    }
}
