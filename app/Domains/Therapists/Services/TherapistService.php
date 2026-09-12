<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Domains\Notifications\Events\System\AccountReactivated;
use App\Domains\Notifications\Events\System\AccountSuspended;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Actions\CreateTherapistWithSubscriptionAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Interface\Repositories\ITherapistDeletionGuardRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistFieldGuard;
use App\Domains\Therapists\Support\TherapistSubscriptionSnapshots;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TherapistService implements ITherapistService
{
    public const STATS_CACHE_KEY = 'admin:therapists:stats';

    public const SUBSCRIPTION_DASHBOARD_STATS_CACHE_KEY = 'admin:dashboard:subscription_stats';

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAuditLogService $auditLogService,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly INotificationService $notificationService,
        private readonly PhoneE164Normalizer $phoneNormalizer,
        private readonly TherapistFieldGuard $fieldGuard,
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
        private readonly ITherapistDeletionGuardRepository $deletionGuardRepository,
        private readonly R2ObjectCleanupService $objectCleanupService,
        private readonly CreateTherapistWithSubscriptionAction $createTherapistWithSubscriptionAction,
    ) {}

    public function createTherapist(CreateTherapistDTO $dto): TherapistProfile
    {
        return $this->createTherapistWithSubscriptionAction->execute($dto);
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
                        $subscriptionUpdates['plan_json'] = TherapistSubscriptionSnapshots::plan($newPlan);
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
                    'plan_json' => $plan !== null ? TherapistSubscriptionSnapshots::plan($plan) : null,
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
