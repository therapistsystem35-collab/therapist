<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

/**
 * Read-model for Admin TherapistDetails header / edit form hydration.
 * Storage / export / WhatsApp remain page side-effects after apply.
 */
final readonly class TherapistAdminDetailData
{
    /**
     * @param  array{
     *     therapist_id: int,
     *     first_name: string,
     *     middle_name: string,
     *     last_name: string,
     *     email: string,
     *     phone: string,
     *     date_of_birth: string,
     *     type: string,
     *     license_nb: string,
     *     clinic_address: string,
     *     password: string,
     *     password_confirmation: string
     * }  $editData
     */
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public bool $therapistHasKnownPassword,
        public string $therapistName,
        public string $therapistEmail,
        public string $therapistAvatarInitials,
        public bool $isActive,
        public bool $canResendActivationLink,
        public string $accountStatus,
        public string $verificationStatus,
        public string $subscriptionPlan,
        public string $subscriptionStatus,
        public string $paymentStatus,
        public int $totalPatients,
        public ?int $maxPatients,
        public bool $planMaxPatientsUnlimited,
        public ?int $planMaxPatients,
        public int $extraPatients,
        public string $patientLimitBreakdown,
        public string $specialty,
        public string $registrationDate,
        public string $lastLoginAt,
        public string $phone,
        public string $licenseNb,
        public string $clinicAddress,
        public string $dateOfBirth,
        public string|int $planId,
        public string $reminderMode,
        public string $reminderModeLabel,
        public string $reminderTimeLabel,
        public string $renewalDate,
        public string $subscriptionEndsAt,
        public string $subscriptionEndsAtHuman,
        public ?int $subscriptionDaysRemaining,
        public string $subscriptionEndsState,
        public string $licenseReviewNotes,
        public array $editData,
        public bool $canEditPatientIdentity = false,
    ) {}
}
