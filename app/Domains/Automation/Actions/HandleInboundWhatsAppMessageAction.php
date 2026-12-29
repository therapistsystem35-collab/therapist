<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Clients\MetaGraphWhatsAppClient;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Interface\Support\IInboundSenderContactResolver;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use Illuminate\Support\Facades\Cache;

/**
 * Someone wrote to the TheraLink sender. It only sends notifications, so it answers once per
 * sender per 24 hours, in English and Arabic, and points to the therapist: by number when the
 * sender is a patient (or guardian) with a recent or upcoming appointment. The inbound text is
 * never read, echoed or stored. Free-form text is allowed because the sender opened the window.
 * The reply draws from the shared send budget's global windows and cooldown only: Meta does not
 * count it against the daily recipient limit. Over budget it throws WhatsAppSendDeferred and the
 * webhook job retries (statuses and this reply are both safe to repeat).
 */
final class HandleInboundWhatsAppMessageAction
{
    public const string AUTO_REPLY_TEMPLATE = OutboundMessage::TEMPLATE_AUTO_REPLY;

    private const int WINDOW_SECONDS = 86_400;

    /**
     * Not a question from a person: a reaction to one of ours, a type WhatsApp could not read, or a
     * tap on one of our buttons (quick reply or reply button). A tap is recorded by
     * ProcessWhatsAppButtonReplyAction and gets no auto-reply.
     */
    private const array IGNORED_TYPES = ['reaction', 'unsupported', 'system', 'ephemeral', 'button', 'interactive'];

    public function __construct(
        private readonly MetaGraphWhatsAppClient $client,
        private readonly IInboundSenderContactResolver $contacts,
        private readonly IOutboundMessageRepository $messages,
        private readonly AuditLogService $auditLogService,
        private readonly WhatsAppSendBudget $budget,
    ) {}

    public function execute(string $fromDigits, string $type = 'text'): void
    {
        $digits = preg_replace('/\D+/', '', $fromDigits) ?? '';

        if ($digits === '' || in_array($type, self::IGNORED_TYPES, true)) {
            return;
        }

        $key = 'whatsapp:auto-reply:'.hash('sha256', $digits);

        if (! Cache::add($key, true, self::WINDOW_SECONDS)) {
            return;
        }

        $decision = $this->budget->acquire(WhatsAppSendClass::Standard, null);

        if (! $decision->allowed && $decision->reason !== null) {
            // Let the retried webhook job answer this sender.
            Cache::forget($key);

            throw new WhatsAppSendDeferred($decision->reason, $decision->retryAfterSeconds);
        }

        $sender = '+'.$digits;
        $recipientHash = WhatsAppRecipientHash::fromE164($sender);
        $therapistPhone = $this->contacts->therapistPhoneFor($sender);

        try {
            $wamid = $this->client->sendText($digits, self::text($therapistPhone));
        } catch (MetaWhatsAppApiException $e) {
            // Let the next message from this sender try again.
            Cache::forget($key);

            try {
                $this->messages->recordFailedSend(
                    self::AUTO_REPLY_TEMPLATE,
                    null,
                    null,
                    $e->graphCode !== null ? (string) $e->graphCode : null,
                    WhatsAppProvider::META,
                    null,
                    $recipientHash,
                );
            } catch (\Throwable) {
                // The failure is reported below either way.
            }

            try {
                SystemErrorReporter::report('whatsapp.auto_reply_failed', 'warning', [
                    'graph_code' => $e->graphCode,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }

            return;
        }

        // Logged for delivery status; analytics leave auto replies out of every count.
        $this->messages->recordAccepted($wamid, self::AUTO_REPLY_TEMPLATE, null, null, 'accepted', WhatsAppProvider::META, null, $recipientHash);

        $this->auditLogService->log(
            AuditAction::WhatsappInboundAutoreplied,
            null,
            null,
            [],
            [
                'channel' => 'whatsapp',
                'sender_masked' => LogRedactor::maskPhone($sender),
                'therapist_matched' => $therapistPhone !== null,
            ],
        );
    }

    public static function text(?string $therapistPhone): string
    {
        if ($therapistPhone === null) {
            return __('whatsapp.auto_reply', [], 'en')."\n\n".__('whatsapp.auto_reply', [], 'ar');
        }

        return __('whatsapp.auto_reply_with_therapist', ['phone' => $therapistPhone], 'en')
            ."\n\n"
            .__('whatsapp.auto_reply_with_therapist', ['phone' => $therapistPhone], 'ar');
    }
}
