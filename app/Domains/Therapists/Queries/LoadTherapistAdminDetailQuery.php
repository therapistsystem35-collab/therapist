<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Queries;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Users\Interface\Services\IUserAccountStatusService;
use App\Domains\Users\Presenters\UserNamePresenter;
use BackedEnum;
use Illuminate\Support\Carbon;

final class LoadTherapistAdminDetailQuery
{
    public function __construct(
        private readonly ITherapistRepository $therapists,
        private readonly IPatientRepository $patients,
        private readonly IQuotaLimitRepository $quotaLimits,
        private readonly IUserAccountStatusService $userAccountStatus,
    ) {}

    public function execute(int $therapistProfileId): ?TherapistAdminDetailData
    {
        $profile = $this->therapists->findByIdForAdminDetail($therapistProfileId);

        if ($profile === null) {
            return null;
        }

        $user = $profile->user;
        $subscription = $user->subscriptions()->latest('id')->first();
        $latestPlanSubscription = $user->subscriptions()
            ->whereNotNull('plan_id')
            ->latest('id')
            ->first();

        $isActive = (bool) $user->is_active;
        $subscriptionExpired = $profile->subscription_ends_at !== null
            && $profile->subscription_ends_at->isPast();

        if ($profile->subscription_ends_at === null && $latestPlanSubscription === null) {
            $subscriptionStatus = 'None';
        } elseif ($latestPlanSubscription !== null) {
            $subscriptionStatus = match ($latestPlanSubscription->status) {
                SubscriptionStatus::Cancelled => 'Cancelled',
                SubscriptionStatus::Expired => 'Expired',
                SubscriptionStatus::Active => $subscriptionExpired ? 'Expired' : 'Active',
            };
        } else {
            $subscriptionStatus = $subscriptionExpired ? 'Expired' : 'Active';
        }

        $totalPatients = $this->patients->countForTherapist((int) $profile->user_id);
        $maxPatients = $profile->max_patients !== null
            ? (int) $profile->max_patients
            : null;

        $planJson = is_array($latestPlanSubscription?->plan_json) ? $latestPlanSubscription->plan_json : [];
        $resolvedPlanMax = $latestPlanSubscription?->plan?->max_patients
            ?? (isset($planJson['max_patients']) ? (int) $planJson['max_patients'] : null);

        $planMaxPatientsUnlimited = TherapistUsageFormatter::isUnlimited(
            $resolvedPlanMax !== null ? (int) $resolvedPlanMax : null,
        );
        $planMaxPatients = $planMaxPatientsUnlimited
            ? null
            : ($resolvedPlanMax !== null ? (int) $resolvedPlanMax : null);
        $extraPatients = $this->quotaLimits->sumNumberForTherapist(
            (int) $profile->user_id,
            QuotaLimitType::Patients,
        );

        [$reminderMode, $reminderModeLabel, $reminderTimeLabel] = $this->reminderLabels($profile);
        [$endsAt, $endsAtHuman, $daysRemaining, $endsState] = $this->subscriptionEndsFields($profile);

        $phone = $user->phone ?? '';
        $licenseNb = $profile->license_nb ?? '';
        $clinicAddress = $profile->clinic_address ?? '';
        $dateOfBirth = $user->date_of_birth?->format('Y-m-d') ?? '';
        $therapistEmail = $user->email;

        $typeValue = $profile->type instanceof BackedEnum
            ? $profile->type->value
            : (string) ($profile->type ?? '');

        return new TherapistAdminDetailData(
            therapistProfileId: $therapistProfileId,
            therapistUserId: (int) $user->id,
            therapistHasKnownPassword: $this->userAccountStatus->hasKnownPassword($user),
            therapistName: UserNamePresenter::format($user),
            therapistEmail: $therapistEmail,
            therapistAvatarInitials: UserNamePresenter::initials($user),
            isActive: $isActive,
            canResendActivationLink: trim((string) ($user->phone ?? '')) !== ''
                && $this->userAccountStatus->canReceiveActivationResend($user),
            accountStatus: $isActive ? 'Active' : 'Suspended',
            verificationStatus: 'Verified',
            subscriptionPlan: $subscription?->plan?->name
                ?? (is_array($subscription?->plan_json) ? ($subscription->plan_json['name'] ?? 'None') : 'None'),
            subscriptionStatus: $subscriptionStatus,
            paymentStatus: $subscriptionStatus,
            totalPatients: $totalPatients,
            maxPatients: $maxPatients,
            planMaxPatientsUnlimited: $planMaxPatientsUnlimited,
            planMaxPatients: $planMaxPatients,
            extraPatients: $extraPatients,
            patientLimitBreakdown: TherapistUsageFormatter::formatPatientLimitBreakdown(
                $planMaxPatients,
                $planMaxPatientsUnlimited,
                $extraPatients,
                $maxPatients,
            ),
            specialty: $profile->type instanceof BackedEnum
                ? $profile->type->value
                : ($profile->type ?? 'N/A'),
            registrationDate: $profile->created_at?->format('Y-m-d') ?? 'N/A',
            lastLoginAt: $user->last_login_at?->format('M j, Y · g:i A') ?? '—',
            phone: $phone,
            licenseNb: $licenseNb,
            clinicAddress: $clinicAddress,
            dateOfBirth: $dateOfBirth,
            planId: $subscription?->plan_id ?? '',
            reminderMode: $reminderMode,
            reminderModeLabel: $reminderModeLabel,
            reminderTimeLabel: $reminderTimeLabel,
            renewalDate: $profile->subscription_ends_at?->format('Y-m-d') ?? 'N/A',
            subscriptionEndsAt: $endsAt,
            subscriptionEndsAtHuman: $endsAtHuman,
            subscriptionDaysRemaining: $daysRemaining,
            subscriptionEndsState: $endsState,
            licenseReviewNotes: 'No notes available.',
            editData: [
                'therapist_id' => $therapistProfileId,
                'first_name' => $user->first_name,
                'middle_name' => $user->middle_name ?? '',
                'last_name' => $user->last_name,
                'email' => $therapistEmail,
                'phone' => $phone,
                'date_of_birth' => $dateOfBirth,
                'type' => $typeValue,
                'license_nb' => $licenseNb,
                'clinic_address' => $clinicAddress,
                'password' => '',
                'password_confirmation' => '',
            ],
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function reminderLabels(TherapistProfile $profile): array
    {
        $mode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;

        $timeLabel = $mode === ReminderMode::FixedTime
            ? $this->formatReminderTimeLabel(
                is_string($profile->reminder_time) ? $profile->reminder_time : null,
            )
            : '';

        return [$mode->value, $mode->label(), $timeLabel];
    }

    private function formatReminderTimeLabel(?string $time): string
    {
        $trimmed = trim((string) ($time ?? ''));

        if ($trimmed === '') {
            return '—';
        }

        $parsed = Carbon::createFromFormat('H:i:s', $trimmed)
            ?: Carbon::createFromFormat('H:i', preg_match('/^(\d{2}:\d{2})/', $trimmed, $matches) === 1 ? $matches[1] : $trimmed);

        if ($parsed instanceof Carbon) {
            return $parsed->format('g:i A');
        }

        return $trimmed;
    }

    /**
     * @return array{0: string, 1: string, 2: ?int, 3: string}
     */
    private function subscriptionEndsFields(TherapistProfile $profile): array
    {
        $endsAt = $profile->subscription_ends_at;

        if ($endsAt === null) {
            return ['', '', null, 'none'];
        }

        $daysRemaining = (int) now()->startOfDay()->diffInDays($endsAt->copy()->startOfDay(), false);

        if ($endsAt->isPast()) {
            $state = 'expired';
        } elseif ($daysRemaining <= 7) {
            $state = 'expiring';
        } else {
            $state = 'active';
        }

        return [
            $endsAt->format('M j, Y · H:i'),
            $endsAt->diffForHumans(),
            $daysRemaining,
            $state,
        ];
    }
}
