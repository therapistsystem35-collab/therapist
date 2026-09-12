<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Core\ExceptionHandling\UncaughtExceptionReporter;
use App\Domains\Notifications\Events\System\AccountReactivated;
use App\Domains\Notifications\Events\System\AccountSuspended;
use App\Domains\Notifications\Events\System\TherapistCreationPostCommitFailed;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Interface\Repositories\ITherapistDeletionGuardRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistFieldGuard;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TherapistService implements ITherapistService
{
    public const STATS_CACHE_KEY = 'admin:therapists:stats';

    public const SUBSCRIPTION_DASHBOARD_STATS_CACHE_KEY = 'admin:dashboard:subscription_stats';

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAuditLogService $auditLogService,
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly INotificationService $notificationService,
        private readonly PhoneE164Normalizer $phoneNormalizer,
        private readonly TherapistFieldGuard $fieldGuard,
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
        private readonly UncaughtExceptionReporter $exceptionReporter,
        private readonly ITherapistDeletionGuardRepository $deletionGuardRepository,
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    public function createTherapist(CreateTherapistDTO $dto): TherapistProfile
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
            $user->assignRole(UserRole::Therapist);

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

            $profile = $this->therapistRepository->create($user, $profileData);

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

            $planSnapshot = $plan !== null ? $this->buildPlanSnapshot($plan) : null;

            if ($planSnapshot !== null && $customDuration !== null) {
                $planSnapshot['billing_mode'] = 'custom_admin';
            }

            $discountSnapshot = match (true) {
                $discount !== null => $this->buildDiscountSnapshot($discount),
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

            $this->paymentGateway->charge($subscription, $totalPrice);

            return $profile;
        });

        $postCommitStep = 'creation audit';

        try {
            $this->auditLogService->log(
                'therapist.created',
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
            $this->forgetStatsCache();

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
                    'therapist.created_with_admin_password',
                    $user,
                    null,
                    [],
                    ['user_id' => (int) $user->id],
                );

                $postCommitStep = 'login-ready WhatsApp';
                app(SendLoginReadyMessageAction::class)->execute($user);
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
                'therapist.creation_post_commit_failed',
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

    // kel shi mntrko fade bel dtos bthoto null d8re
    public function updateTherapist(int $therapistId, UpdateTherapistDTO $dto): TherapistProfile
    {
        $profile = $this->therapistRepository->findById($therapistId);

        $normalizedPhone = $dto->phone !== null && $dto->phone !== ''
            ? $this->normalizePhoneOrFail($dto->phone)
            : null;

        $this->fieldGuard->assertValidForUpdate((int) $profile->user_id, $dto, $normalizedPhone);

        $userUpdates = array_filter([
            'email' => $dto->email,
            'phone' => $normalizedPhone,
            'date_of_birth' => $dto->dateOfBirth,
        ], static fn ($value) => $value !== null && $value !== '');

        if ($dto->firstName !== null && $dto->lastName !== null) {
            $userUpdates['first_name'] = $dto->firstName;
            $userUpdates['middle_name'] = $dto->middleName;
            $userUpdates['last_name'] = $dto->lastName;
        }

        if ($dto->password !== null && $dto->password !== '') {
            $userUpdates['password'] = Hash::make($dto->password);
        }

        if ($userUpdates !== []) {
            $profile->user->update($userUpdates);
        }

        $profileExtraUpdates = [];

        if ($dto->planId !== null || $dto->durationMonths !== null) {
            $latestSubscription = $profile->user
                ->subscriptions()
                ->latest('id')
                ->first();

            $previousPlanId = $latestSubscription !== null ? (int) $latestSubscription->plan_id : null;

            if ($latestSubscription !== null) {
                $subscriptionUpdates = [];

                if ($dto->planId !== null) {
                    $subscriptionUpdates['plan_id'] = $dto->planId;

                    $newPlan = SubscriptionPlan::query()->find($dto->planId);
                    if ($newPlan !== null) {
                        $subscriptionUpdates['plan_json'] = $this->buildPlanSnapshot($newPlan);
                        $subscriptionUpdates['total_price'] = (float) $newPlan->price;
                    }
                }

                if ($subscriptionUpdates !== []) {
                    $latestSubscription->update($subscriptionUpdates);
                }

                if ($dto->planId !== null) {
                    $this->logPlanChange($profile, $previousPlanId, $dto->planId);
                }
            } elseif ($dto->planId !== null) {
                $months = $dto->durationMonths ?? 1;
                $plan = SubscriptionPlan::query()->find($dto->planId);

                $this->subscriptionRepository->cancelActiveRowsForTherapist((int) $profile->user->id);

                $totalPrice = $plan !== null ? (float) $plan->price : 0.0;

                $subscription = Subscription::create([
                    'therapist_id' => $profile->user->id,
                    'plan_id' => $dto->planId,
                    'plan_json' => $plan !== null ? $this->buildPlanSnapshot($plan) : null,
                    'discount_json' => null,
                    'discount_id' => null,
                    'total_price' => $totalPrice,
                    'status' => SubscriptionStatus::Active,
                ]);

                $this->paymentGateway->charge($subscription, $totalPrice);

                $this->logPlanChange($profile, null, $dto->planId);

                if ($dto->durationMonths === null) {
                    $profileExtraUpdates['subscription_ends_at'] = SubscriptionDurationCalculator::extendFromCurrent(
                        $profile->subscription_ends_at,
                        SubscriptionDurationCalculator::daysFromMonths($months),
                    );
                }
            }

            if ($dto->durationMonths !== null) {
                $profileExtraUpdates['subscription_ends_at'] = SubscriptionDurationCalculator::extendFromCurrent(
                    $profile->subscription_ends_at,
                    SubscriptionDurationCalculator::daysFromMonths($dto->durationMonths),
                );
            }
        }

        $updated = $this->therapistRepository->update(
            $profile,
            array_merge($dto->toArray(), $profileExtraUpdates),
        );

        $this->forgetStatsCache();

        return $updated;
    }

    public function toggleTherapistStatus(int $therapistId, bool $isActive): void
    {
        $profile = $this->therapistRepository->findById($therapistId);

        $wasActive = (bool) $profile->user->is_active;
        $profile->user->update(['is_active' => $isActive]);

        $revokedSessionCount = 0;
        if ($wasActive && ! $isActive) {
            $revokedSessionCount = $this->revokeUserSessionsAction->execute(
                $profile->user->fresh(),
                rotateRememberToken: true,
            );
        }

        $this->auditLogService->log(
            $isActive ? 'therapist.reactivated' : 'therapist.suspended',
            $profile,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            $isActive ? [] : ['revoked_session_count' => $revokedSessionCount],
        );

        $profile->load('user');
        $fromUserId = $this->systemUserId();

        if ($fromUserId !== null) {
            $therapistName = $profile->user->first_name.' '.$profile->user->last_name;

            if ($isActive) {
                $this->notificationService->notify(new AccountReactivated(
                    therapistUserId: (int) $profile->user_id,
                    fromUserId: $fromUserId,
                    therapistName: $therapistName,
                ));
            } else {
                $this->notificationService->notify(new AccountSuspended(
                    therapistUserId: (int) $profile->user_id,
                    fromUserId: $fromUserId,
                    therapistName: $therapistName,
                ));
            }
        }

        $this->forgetStatsCache();
    }

    public function deleteTherapist(int $therapistId): void
    {
        DB::transaction(function () use ($therapistId): void {
            $profile = $this->therapistRepository->findById($therapistId);
            $userId = (int) $profile->user_id;

            User::query()
                ->where('id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            $blockingReasons = $this->deletionGuardRepository->getBlockingReasons($userId);

            if ($blockingReasons !== []) {
                throw new \DomainException(implode(' ', $blockingReasons));
            }

            $actorId = auth()->id() !== null ? (int) auth()->id() : null;
            $this->auditLogService->log(
                'therapist.deleted',
                $profile,
                $actorId,
                [],
                ['therapist_user_id' => $userId],
            );

            $this->cleanupTherapistDocumentObjects($profile, $userId, $actorId);

            // Hard-delete so DB-level cascadeOnDelete() constraints actually fire.
            $profile->user->forceDelete();
        });

        $this->forgetStatsCache();
    }

    private function cleanupTherapistDocumentObjects(
        TherapistProfile $profile,
        int $userId,
        ?int $actorId,
    ): void {
        $injuryIds = DB::table('injuries')
            ->where('user_id', $userId)
            ->orWhere('therapist_id', $userId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $sessionIds = DB::table('workout_sessions')
            ->where('therapist_id', $userId)
            ->when(
                $injuryIds !== [],
                static fn ($query) => $query->orWhereIn('injury_id', $injuryIds),
            )
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $rowsByTable = [
            'patient_document' => DB::table('patient_document')
                ->where('user_id', $userId)
                ->orWhere('uploaded_by', $userId)
                ->get(['id', 'file_path']),
            'injury_documents' => DB::table('injury_documents')
                ->where('uploaded_by', $userId)
                ->when(
                    $injuryIds !== [],
                    static fn ($query) => $query->orWhereIn('injury_id', $injuryIds),
                )
                ->get(['id', 'file_path']),
            'session_documents' => DB::table('session_documents')
                ->where('uploaded_by', $userId)
                ->when(
                    $sessionIds !== [],
                    static fn ($query) => $query->orWhereIn('session_id', $sessionIds),
                )
                ->get(['id', 'file_url']),
            'exercise_documents' => DB::table('exercise_documents')
                ->where('uploaded_by', $userId)
                ->get(['id', 'file_path']),
        ];

        $pendingDeleteIds = [];
        $paths = [];

        foreach ($rowsByTable as $table => $rows) {
            $pathColumn = $table === 'session_documents' ? 'file_url' : 'file_path';
            $pendingDeleteIds[$table] = [];

            foreach ($rows as $row) {
                $pendingDeleteIds[$table][] = (int) $row->id;
                $storedPath = (string) $row->{$pathColumn};
                $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

                if ($normalizedPath !== '') {
                    $paths[$normalizedPath] ??= $storedPath;
                }
            }
        }

        foreach ($paths as $storedPath) {
            $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: $storedPath,
                pendingDeleteIds: $pendingDeleteIds,
                sourceType: $profile->getMorphClass(),
                sourceId: (int) $profile->id,
                actorId: $actorId,
            );
        }
    }

    public function getAll(): Collection
    {
        return $this->therapistRepository->getAll();
    }

    public function getFilteredTherapists(FilterTherapistsDTO $dto, int $page = 1): LengthAwarePaginator
    {
        return $this->therapistRepository->filterTherapists($dto, max(1, $page));
    }

    public function findById(int $id): TherapistProfile
    {
        return $this->therapistRepository->findById($id);
    }

    public function stats(): array
    {
        return cache()->remember(self::STATS_CACHE_KEY, 60, function (): array {
            return $this->therapistRepository->countByStatus();
        });
    }

    public function subscriptionDashboardStats(): array
    {
        return cache()->remember(self::SUBSCRIPTION_DASHBOARD_STATS_CACHE_KEY, 60, function (): array {
            return [
                'active_count' => $this->therapistRepository->countActiveSubscriptions(),
                'expiring_seven_days' => $this->therapistRepository->countExpiringInSevenDayWindow(),
            ];
        });
    }

    private function forgetStatsCache(): void
    {
        cache()->forget(self::STATS_CACHE_KEY);
        cache()->forget(self::SUBSCRIPTION_DASHBOARD_STATS_CACHE_KEY);
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPlanSnapshot(SubscriptionPlan $plan): array
    {
        return [
            'id' => (int) $plan->id,
            'name' => $plan->name,
            'price' => (float) $plan->price,
            'max_patients' => (int) $plan->max_patients,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'has_1_month' => (bool) $plan->has_1_month,
            'has_12_month' => (bool) $plan->has_12_month,
            'duration_days' => $plan->duration_days !== null ? (int) $plan->duration_days : null,
            'is_free_trial' => (bool) $plan->is_free_trial,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDiscountSnapshot(DiscountSubscriptionPlan $discount): array
    {
        return [
            'id' => (int) $discount->id,
            'discount_type' => $discount->discount_type instanceof DiscountType
                ? $discount->discount_type->value
                : (string) $discount->discount_type,
            'discount_value' => (float) $discount->discount_value,
            'is_active' => (bool) $discount->is_active,
            'expiry_date' => $discount->expiry_date?->format('Y-m-d'),
            'has_1_month' => (bool) $discount->has_1_month,
            'has_12_month' => (bool) $discount->has_12_month,
        ];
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
            'therapist.plan_changed',
            $profile,
            null,
            $oldValues,
            [
                'plan_id' => $newPlanId,
                'plan_name' => $newPlan?->name,
            ],
        );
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
