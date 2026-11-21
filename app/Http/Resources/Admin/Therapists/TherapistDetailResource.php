<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Exports\DTO\TherapistExportStatusData;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin therapist page header and profile tab.
 *
 * @mixin TherapistAdminDetailData
 */
final class TherapistDetailResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $storage  StorageService::getStats()
     */
    public function __construct(
        TherapistAdminDetailData $detail,
        private readonly TherapistExportStatusData $export,
        private readonly array $storage,
    ) {
        parent::__construct($detail);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistAdminDetailData $detail */
        $detail = $this->resource;

        return [
            'id' => EncryptedId::encode($detail->therapistProfileId),
            'name' => $detail->therapistName,
            'email' => $detail->therapistEmail,
            'initials' => $detail->therapistAvatarInitials,
            'is_active' => $detail->isActive,
            'can_edit_patient_identity' => $detail->canEditPatientIdentity,
            'can_resend_activation' => $detail->canResendActivationLink,
            'has_known_password' => $detail->therapistHasKnownPassword,
            'account_status' => $detail->accountStatus,
            'subscription_plan' => $detail->subscriptionPlan,
            'subscription_status' => $detail->subscriptionStatus,
            'total_patients' => $detail->totalPatients,
            'max_patients' => $detail->maxPatients,
            'plan_max_patients' => $detail->planMaxPatients,
            'plan_max_patients_unlimited' => $detail->planMaxPatientsUnlimited,
            'extra_patients' => $detail->extraPatients,
            'patient_limit_breakdown' => $detail->patientLimitBreakdown,
            'specialty' => $detail->specialty,
            'registration_date' => $detail->registrationDate,
            'last_login_at' => $detail->lastLoginAt,
            'phone' => $detail->phone,
            'phone_display' => app(PhoneDisplayFormatter::class)->format($detail->phone, '—'),
            'license_nb' => $detail->licenseNb,
            'clinic_address' => $detail->clinicAddress,
            'date_of_birth' => $detail->dateOfBirth,
            'reminder_mode' => $detail->reminderMode,
            'reminder_mode_label' => $detail->reminderModeLabel,
            'reminder_time_label' => $detail->reminderTimeLabel,
            'renewal_date' => $detail->renewalDate,
            'subscription_ends_at' => $detail->subscriptionEndsAt,
            'subscription_ends_at_human' => $detail->subscriptionEndsAtHuman,
            'subscription_days_remaining' => $detail->subscriptionDaysRemaining,
            'subscription_ends_state' => $detail->subscriptionEndsState,
            'edit' => [
                'first_name' => $detail->editData['first_name'],
                'middle_name' => $detail->editData['middle_name'],
                'last_name' => $detail->editData['last_name'],
                'email' => $detail->editData['email'],
                'phone' => $detail->editData['phone'],
                'date_of_birth' => $detail->editData['date_of_birth'],
                'type' => $detail->editData['type'],
                'license_nb' => $detail->editData['license_nb'],
                'clinic_address' => $detail->editData['clinic_address'],
            ],
            'export' => (new TherapistExportStatusResource($this->export))->resolve($request),
            'storage' => $this->storage,
            'adjust_storage_quota' => false,
        ];
    }
}
