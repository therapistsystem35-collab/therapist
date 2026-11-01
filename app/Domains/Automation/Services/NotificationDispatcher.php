<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Channels\QueueingMessageChannel;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Channels\IQueueableMessageChannel;
use App\Domains\Automation\Support\ActivationWhatsAppVariables;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;

class NotificationDispatcher
{
    private readonly IQueueableMessageChannel $sendOrQueue;

    public function __construct(
        private readonly IMessageChannel $messageChannel,
        private readonly AdminSettingService $adminSettingService,
    ) {
        $this->sendOrQueue = new QueueingMessageChannel($messageChannel);
    }

    /**
     * True when the message went out now or was put on the whatsapp queue because the send budget
     * held it; the receipt says which. False when it was skipped or the provider refused it.
     *
     * @param  WhatsAppQueuedAudit|null  $sentAudit  written by the queued job once a queued message goes out
     */
    public function sendActivationMessage(
        User $patient,
        string $activationUrl,
        string $activationToken,
        ?WhatsAppQueuedAudit $sentAudit = null,
        ?WhatsAppSendReceipt $receipt = null,
    ): bool {
        $phone = $this->resolvePhone($patient);

        if ($phone === null) {
            try {
                SystemErrorReporter::report('notification.skipped_no_phone', 'warning', [
                    'user_id' => (int) $patient->id,
                    'url' => request()?->fullUrl(),
                ]);
            } catch (\Throwable) {
                // Logging must never throw.
            }

            return false;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            try {
                SystemErrorReporter::report('notification.skipped_whatsapp_reminders_disabled', 'warning', [
                    'user_id' => (int) $patient->id,
                    'url' => request()?->fullUrl(),
                ]);
            } catch (\Throwable) {
                // Logging must never throw.
            }

            return false;
        }

        $body = $this->buildMessage($patient, $activationUrl);

        try {
            $outcome = $this->sendOrQueue->sendOrQueue(new MessageData(
                to: $phone,
                body: $body,
                variables: ActivationWhatsAppVariables::fromToken($activationToken),
                contentSid: ActivationWhatsAppVariables::activationTemplateSid(),
                template: ActivationWhatsAppVariables::metaMessage($activationToken),
                context: new MessageContext(MessageContext::USER, (int) $patient->id),
            ), $sentAudit);
        } catch (MessageDeliveryException $e) {
            try {
                SystemErrorReporter::report('notification.delivery_failed', 'error', [
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                    'user_id' => auth()->id(),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }
            // Swallowed — notification failure must never block activation.

            return false;
        }

        if ($receipt !== null) {
            $receipt->outcome = $outcome;
        }

        return true;
    }

    private function resolvePhone(User $patient): ?string
    {
        // 1. Patient's own phone.
        $ownPhone = trim((string) ($patient->phone ?? ''));
        if ($ownPhone !== '') {
            return $ownPhone;
        }

        // 2. First linked guardian's phone (oldest link first).
        $guardianUserId = GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->whereNull('guardian_patients.revoked_at')
            ->where('patients.user_id', $patient->id)
            ->orderBy('guardian_patients.created_at')
            ->value('guardian_patients.guardian_user_id');

        if ($guardianUserId !== null) {
            $guardianPhone = trim((string) (User::query()->where('id', $guardianUserId)->value('phone') ?? ''));
            if ($guardianPhone !== '') {
                return $guardianPhone;
            }
        }

        return null;
    }

    private function buildMessage(User $patient, string $activationUrl): string
    {
        $firstName = trim((string) ($patient->first_name ?? 'Patient'));

        return implode("\n", [
            "Hello {$firstName}, your TheraLink portal is ready.",
            "Activate your account: {$activationUrl}",
            'This link expires in 48 hours.',
        ]);
    }
}
