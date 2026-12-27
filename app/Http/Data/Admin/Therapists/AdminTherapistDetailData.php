<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Exports\DTO\TherapistExportStatusData;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/therapists/{therapist}: the admin therapist page (by therapist profile id). */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminTherapistDetailData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public string $initials,
        public bool $isActive,
        public bool $canEditPatientIdentity,
        public bool $canResendActivation,
        public bool $hasKnownPassword,
        public string $accountStatus,
        public string $subscriptionPlan,
        public string $subscriptionStatus,
        public int $totalPatients,
        public ?int $maxPatients,
        public ?int $planMaxPatients,
        public bool $planMaxPatientsUnlimited,
        public int $extraPatients,
        public string $patientLimitBreakdown,
        public string $specialty,
        public string $registrationDate,
        public string $lastLoginAt,
        public string $phone,
        public string $phoneDisplay,
        public string $licenseNb,
        public string $clinicAddress,
        public string $dateOfBirth,
        public string $reminderMode,
        public string $reminderModeLabel,
        public string $reminderTimeLabel,
        public string $renewalDate,
        public string $subscriptionEndsAt,
        public string $subscriptionEndsAtHuman,
        public ?int $subscriptionDaysRemaining,
        public string $subscriptionEndsState,
        public TherapistEditData $edit,
        public TherapistExportStatusViewData $export,
        public TherapistStorageData $storage,
        public bool $adjustStorageQuota,
    ) {}

    /** @param  array<string, mixed>  $storage  StorageService::getStats() */
    public static function forDetail(TherapistAdminDetailData $detail, TherapistExportStatusData $export, array $storage): self
    {
        return new self(
            id: EncryptedId::encode($detail->therapistProfileId),
            name: $detail->therapistName,
            email: $detail->therapistEmail,
            initials: $detail->therapistAvatarInitials,
            isActive: $detail->isActive,
            canEditPatientIdentity: $detail->canEditPatientIdentity,
            canResendActivation: $detail->canResendActivationLink,
            hasKnownPassword: $detail->therapistHasKnownPassword,
            accountStatus: $detail->accountStatus,
            subscriptionPlan: $detail->subscriptionPlan,
            subscriptionStatus: $detail->subscriptionStatus,
            totalPatients: $detail->totalPatients,
            maxPatients: $detail->maxPatients,
            planMaxPatients: $detail->planMaxPatients,
            planMaxPatientsUnlimited: $detail->planMaxPatientsUnlimited,
            extraPatients: $detail->extraPatients,
            patientLimitBreakdown: $detail->patientLimitBreakdown,
            specialty: $detail->specialty,
            registrationDate: $detail->registrationDate,
            lastLoginAt: $detail->lastLoginAt,
            phone: $detail->phone,
            phoneDisplay: app(PhoneDisplayFormatter::class)->format($detail->phone, '—'),
            licenseNb: $detail->licenseNb,
            clinicAddress: $detail->clinicAddress,
            dateOfBirth: $detail->dateOfBirth,
            reminderMode: $detail->reminderMode,
            reminderModeLabel: $detail->reminderModeLabel,
            reminderTimeLabel: $detail->reminderTimeLabel,
            renewalDate: $detail->renewalDate,
            subscriptionEndsAt: $detail->subscriptionEndsAt,
            subscriptionEndsAtHuman: $detail->subscriptionEndsAtHuman,
            subscriptionDaysRemaining: $detail->subscriptionDaysRemaining,
            subscriptionEndsState: $detail->subscriptionEndsState,
            edit: TherapistEditData::from($detail->editData),
            export: TherapistExportStatusViewData::forStatus($export),
            storage: TherapistStorageData::from($storage),
            adjustStorageQuota: false,
        );
    }
}
