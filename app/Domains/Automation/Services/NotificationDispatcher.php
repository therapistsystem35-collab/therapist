<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Models\User;

final class NotificationDispatcher implements INotificationDispatcher
{
    public function __construct(
        private readonly IMessageChannel $messageChannel,
    ) {}

    public function sendActivationMessage(User $patient, string $activationUrl): void
    {
        $phone = $this->resolvePhone($patient);

        if ($phone === null) {
            try {
                SystemError::create([
                    'message_stack_trace' => 'Portal activation message skipped: no phone on file for patient user_id='.$patient->id,
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ]);
            } catch (\Throwable) {
                // Logging must never throw.
            }

            return;
        }

        $body = $this->buildMessage($patient, $activationUrl);

        $token = str_contains($activationUrl, '/activate/')
            ? last(explode('/activate/', $activationUrl))
            : $activationUrl;

        try {
            $this->messageChannel->send(new MessageData(
                to: $phone,
                body: $body,
                variables: ['1' => $token],
                contentSid: (string) config('services.twilio.whatsapp_activation_template'),
            ));
        } catch (MessageDeliveryException $e) {
            try {
                SystemError::create([
                    'message_stack_trace' => $e->getMessage()."\n".$e->getTraceAsString(),
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ]);
            } catch (\Throwable) {
                // Logging must never throw.
            }
            // Swallowed — notification failure must never block activation.
        }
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
