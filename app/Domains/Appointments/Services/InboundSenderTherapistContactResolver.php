<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Support\IInboundSenderContactResolver;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Carbon\CarbonImmutable;

/**
 * For the WhatsApp auto-reply: which therapist's number to give someone who wrote to the
 * TheraLink sender. Only when their number belongs to a patient (or an active guardian of one)
 * with a non cancelled appointment in the last 30 days or later; the nearest upcoming one wins,
 * then the most recent past one. Only that appointment's therapist is named.
 */
final class InboundSenderTherapistContactResolver implements IInboundSenderContactResolver
{
    private const int RECENT_DAYS = 30;

    public function __construct(
        private readonly PhoneE164Normalizer $phones,
        private readonly WhatsAppRecipientNumber $recipientNumber,
    ) {}

    public function therapistPhoneFor(string $senderE164): ?string
    {
        $comparable = $this->phones->comparable($senderE164);

        if ($comparable === '') {
            return null;
        }

        $userIds = User::query()->where('phone_normalized', $comparable)->pluck('id');

        if ($userIds->isEmpty()) {
            return null;
        }

        $patientIds = Patient::query()->whereIn('user_id', $userIds)->pluck('id')
            ->merge(GuardianPatient::query()->whereNull('revoked_at')->whereIn('guardian_user_id', $userIds)->pluck('patient_id'))
            ->unique()
            ->values();

        if ($patientIds->isEmpty()) {
            return null;
        }

        $today = CarbonImmutable::today();
        $base = fn () => AppointmentSchedule::query()
            ->with('therapist')
            ->whereIn('patient_id', $patientIds)
            ->where('status', '!=', AppointmentStatus::Cancelled->value);

        $appointment = $base()->whereDate('date', '>=', $today->toDateString())->orderBy('date')->orderBy('time')->first()
            ?? $base()->whereDate('date', '>=', $today->subDays(self::RECENT_DAYS)->toDateString())->orderByDesc('date')->orderByDesc('time')->first();

        return $this->recipientNumber->toE164($appointment?->therapist?->phone);
    }
}
