<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Automation\Interface\Channels\ISmsChannel;
use App\Domains\Automation\DTO\SmsMessageData;
use App\Domains\Automation\Exceptions\SmsDeliveryException;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

final class NotificationDispatcher implements INotificationDispatcher
{
    public function __construct(
        private readonly ISmsChannel $smsChannel,
        private readonly IPatientSearchService $patientSearchService,
    ) {}

    public function sendActivationSms(User $patient, string $plainTextPassword): void
    {
        $phone = $this->resolvePhone($patient);

        if ($phone === null) {
            try {
                SystemError::create([
                    'message_stack_trace' => 'Portal activation SMS skipped: no phone on file for patient user_id='.$patient->id,
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ]);
            } catch (\Throwable) {
                // Logging must never throw.
            }

            return;
        }

        $body = $this->buildMessage($patient, $phone, $plainTextPassword);

        $this->syncSmsRecipientCredentials($patient, $phone, $plainTextPassword);

        try {
            $this->smsChannel->send(new SmsMessageData(to: $phone, body: $body));
        } catch (SmsDeliveryException $e) {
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

    /**
     * When activation SMS is delivered to a guardian phone on behalf of a
     * phone-less child, the login credential in the message belongs to the
     * guardian user (matched by phone), not the child user row. Sync the
     * temporary password to that guardian-only recipient so /login works.
     *
     * Skips recipients who are also direct patients — their existing credentials
     * must not be overwritten when they are linked as guardian to a new child.
     */
    private function syncSmsRecipientCredentials(User $patientUser, string $phone, string $plainTextPassword): void
    {
        $recipient = $this->patientSearchService->userByNormalizedPhone($phone);

        if ($recipient === null || (int) $recipient->id === (int) $patientUser->id) {
            return;
        }

        if (Patient::query()->where('user_id', $recipient->id)->exists()) {
            return;
        }

        $recipient->forceFill([
            'password' => Hash::make($plainTextPassword),
            'is_temporary_password' => true,
        ])->save();
    }

    private function buildMessage(User $patient, string $phone, string $plainTextPassword): string
    {
        $firstName = trim((string) ($patient->first_name ?? 'Patient'));

        return implode("\n", [
            "Hello {$firstName}, your TheraLink portal is ready.",
            'Visit theralink.care/login',
            "Phone: {$phone}",
            "Password: {$plainTextPassword}",
            'You can change your password after logging in.',
        ]);
    }
}
