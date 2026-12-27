<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Jobs\SendLoginReadyWhatsAppJob;
use App\Core\ExceptionHandling\UncaughtExceptionReporter;
use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Notifications\Events\System\TherapistCreationPostCommitFailed;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Support\TherapistFieldGuard;
use App\Domains\Therapists\Support\TherapistSubscriptionSnapshots;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Allowed Therapists↔Subscriptions orchestrator for Admin therapist create + charge.
 * Do not split user insert and gateway charge across Events (Phase 6).
 */
final class CreateTherapistWithSubscriptionAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AuditLogService $auditLogService,
        private readonly DiscountSubscriptionPlanRepository $discountRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly NotificationService $notificationService,
        private readonly PhoneE164Normalizer $phoneNormalizer,
        private readonly TherapistFieldGuard $fieldGuard,
        private readonly UncaughtExceptionReporter $exceptionReporter,
        private readonly UserService $userService,
    ) {}

    public function execute(CreateTherapistDTO $dto): TherapistProfile
    {
        $normalizedPhone = $this->normalizePhoneOrFail($dto->phone);
        $this->fieldGuard->assertValidForCreate($dto, $normalizedPhone);

        $profile = DB::transaction(function () use ($dto, $normalizedPhone) {
            $plan = SubscriptionPlan::query()->find($dto->planId);

            $user = User::create([
                'first_name' => $dto->firstName,
                'middle_name' => $dto->middleName,
                'last_name' => $dto->lastName,
                'email' => $dto->email,
                'phone' => $normalizedPhone,
                'date_of_birth' => $dto->dateOfBirth,
                'password' => Hash::make(Str::password(40)),
                'is_active' => true,
            ]);
            $this->userService->assignRole($user, UserRole::Therapist);

            $usingDays = $dto->durationDays !== null && $dto->durationDays > 0;
            $customDuration = null;
            $customPercent = null;

            if ($dto->customDurationMonths !== null) {
                if ($plan === null || ! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                    throw new InvalidTherapistDataException('Custom terms are not available for this plan.');
                }

                $customDuration = (int) $dto->customDurationMonths;

                if (! SubscriptionPlanPricing::isValidCustomMonths($customDuration)) {
                    throw new InvalidTherapistDataException('Custom duration must be between 1 and 12 months.');
                }

                $customPercent = round((float) ($dto->customDiscountPercent ?? 0), 2);

                if (! SubscriptionPlanPricing::isValidCustomPercent($customPercent)) {
                    throw new InvalidTherapistDataException('Custom discount must be between 0 and 100 percent.');
                }
            }

            $daysToAdd = match (true) {
                $customDuration !== null => SubscriptionDurationCalculator::daysFromMonths($customDuration),
                $usingDays => $dto->durationDays,
                default => SubscriptionDurationCalculator::daysFromMonths((int) $dto->durationMonths),
            };

            $profileData = [
                'type' => $dto->type->value,
                'license_nb' => $dto->licenseNb,
                'clinic_address' => $dto->clinicAddress,
                'subscription_ends_at' => SubscriptionDurationCalculator::extendFromCurrent(
                    null,
                    $daysToAdd,
                ),
            ];

            if ($plan !== null) {
                $profileData['max_patients'] = (int) $plan->max_patients;
                $profileData['max_storage'] = (int) $plan->max_storage_mb;
            }

            $profile = EndDateChangeReason::because(
                EndDateChangeReason::ADMIN_NEW_THERAPIST,
                fn () => $this->therapistRepository->create($user, $profileData),
            );

            // Re-validate the discount server-side: only an active, non-expired
            // discount that belongs to the chosen plan may be applied.
            // Day-duration plans do not use month billing discounts.
            // Custom terms never combine with a catalog discount.
            $discount = null;
            if ($dto->discountId !== null && ! $usingDays && $customDuration === null) {
                $eligible = $this->discountRepository->findActiveForPlan($dto->planId);
                if ($eligible !== null
                    && (int) $eligible->id === $dto->discountId
                    && SubscriptionPlanPricing::discountAppliesToPeriod($eligible, (int) $dto->durationMonths)
                ) {
                    $discount = $eligible;
                }
            }

            $totalPrice = match (true) {
                $customDuration !== null => SubscriptionPlanPricing::computeTotalFromPercent(
                    (float) ($plan?->price ?? 0),
                    $customDuration,
                    (float) $customPercent,
                ),
                $usingDays => round(max((float) ($plan?->price ?? 0), 0.0), 2),
                default => $plan !== null
                    ? SubscriptionPlanPricing::computeTotal((float) $plan->price, (int) $dto->durationMonths, $discount)
                    : 0.0,
            };

            $planSnapshot = $plan !== null ? TherapistSubscriptionSnapshots::plan($plan) : null;

            if ($planSnapshot !== null && $customDuration !== null) {
                $planSnapshot['billing_mode'] = 'custom_admin';
            }

            $discountSnapshot = match (true) {
                $discount !== null => TherapistSubscriptionSnapshots::discount($discount),
                $customPercent !== null && $customPercent > 0 => SubscriptionPlanPricing::customDiscountSnapshot($customPercent),
                default => null,
            };

            $subscription = Subscription::create([
                'therapist_id' => $user->id,
                'plan_id' => $dto->planId,
                'duration' => match (true) {
                    $customDuration !== null => $customDuration,
                    $usingDays => null,
                    default => $dto->durationMonths,
                },
                'plan_json' => $planSnapshot,
                'discount_json' => $discountSnapshot,
                'discount_id' => $discount?->id,
                'total_price' => $totalPrice,
                'status' => SubscriptionStatus::Active,
            ]);

            // An admin grant is free: the row records the plan, no money.
            $this->paymentGateway->charge($subscription, 0.0);

            event(new TherapistPlanChanged((int) $user->id));

            return $profile;
        });

        $postCommitStep = 'creation audit';

        try {
            $this->auditLogService->log(
                AuditAction::TherapistCreated,
                $profile,
                null,
                [],
                [
                    'type' => $dto->type->value,
                    'license_nb' => $dto->licenseNb,
                ],
            );

            $postCommitStep = 'plan-change audit';
            $this->logPlanChange($profile, null, $dto->planId);

            $postCommitStep = 'statistics cache invalidation';
            cache()->forget('admin:therapists:stats');
            cache()->forget('admin:dashboard:subscription_stats');
            AdminDashboardService::forgetCaches();

            $adminPassword = trim((string) ($dto->password ?? ''));

            if ($adminPassword !== '') {
                $postCommitStep = 'admin password setup';
                $user = $profile->user;
                $user->update([
                    'password' => Hash::make($adminPassword),
                    'portal_enabled_at' => now(),
                ]);

                $postCommitStep = 'admin-password audit';
                $this->auditLogService->log(
                    AuditAction::TherapistCreatedWithAdminPassword,
                    $user,
                    null,
                    [],
                    ['user_id' => (int) $user->id],
                );

                $postCommitStep = 'login-ready WhatsApp queue';
                SendLoginReadyWhatsAppJob::dispatch((int) $user->id)->afterCommit();
            } else {
                $postCommitStep = 'activation WhatsApp dispatch';
                TherapistAccountCreated::dispatch($profile->user);
            }

            $postCommitStep = 'profile refresh';
            $profile->load('user');
        } catch (\Throwable $exception) {
            $this->handleCreatePostCommitFailure($profile, $dto, $postCommitStep, $exception);
        }

        return $profile;
    }

    private function handleCreatePostCommitFailure(
        TherapistProfile $profile,
        CreateTherapistDTO $dto,
        string $failedStep,
        \Throwable $exception,
    ): void {
        $this->reportPostCommitException($exception);

        try {
            $this->auditLogService->log(
                AuditAction::TherapistCreationPostCommitFailed,
                $profile,
                null,
                [],
                [
                    'failed_step' => $failedStep,
                    'exception_class' => $exception::class,
                ],
            );
        } catch (\Throwable $auditException) {
            $this->reportPostCommitException($auditException);
        }

        try {
            $fromUserId = auth()->id();
            if ($fromUserId === null) {
                $fromUserId = $this->systemUserId();
            }

            if ($fromUserId === null) {
                return;
            }

            $therapistName = trim($dto->firstName.' '.$dto->lastName);

            $this->notificationService->notify(new TherapistCreationPostCommitFailed(
                therapistUserId: (int) $profile->user_id,
                fromUserId: (int) $fromUserId,
                therapistName: $therapistName !== '' ? $therapistName : 'Therapist',
                failedStep: $failedStep,
            ));
        } catch (\Throwable $notificationException) {
            $this->reportPostCommitException($notificationException);
        }
    }

    private function reportPostCommitException(\Throwable $exception): void
    {
        try {
            // UncaughtExceptionReporter applies LogRedactor before writing to system_errors.
            $this->exceptionReporter->report($exception);
        } catch (\Throwable) {
            // Observability must never turn a committed create into a failed request.
        }
    }

    private function logPlanChange(TherapistProfile $profile, ?int $oldPlanId, int $newPlanId): void
    {
        if ($oldPlanId !== null && $oldPlanId === $newPlanId) {
            return;
        }

        $oldValues = [];
        if ($oldPlanId !== null) {
            $oldPlan = SubscriptionPlan::query()->find($oldPlanId);
            $oldValues = [
                'plan_id' => $oldPlanId,
                'plan_name' => $oldPlan?->name,
            ];
        }

        $newPlan = SubscriptionPlan::query()->find($newPlanId);

        $this->auditLogService->log(
            AuditAction::TherapistPlanChanged,
            $profile,
            null,
            $oldValues,
            [
                'plan_id' => $newPlanId,
                'plan_name' => $newPlan?->name,
            ],
        );
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function normalizePhoneOrFail(string $phone): string
    {
        $formatted = $this->phoneNormalizer->format($phone);

        if ($formatted === null || ! PhoneNumberRules::isValid($formatted)) {
            throw new InvalidTherapistDataException(
                is_string($formatted) && PhoneNumberRules::isLebanonE164($formatted)
                    ? PhoneNumberRules::lebanonMessage()
                    : 'Phone number must be in E.164 format.',
            );
        }

        return $formatted;
    }
}
