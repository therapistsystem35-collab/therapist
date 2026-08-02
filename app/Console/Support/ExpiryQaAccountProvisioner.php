<?php

declare(strict_types=1);

namespace App\Console\Support;

use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

final class ExpiryQaAccountProvisioner
{
    public const QA_PASSWORD = 'password';

    public const EMAIL_PLAN_GRACE = 'qa-plan-expired@theralink.test';

    public const EMAIL_LOCKED = 'qa-locked@theralink.test';

    /** @var list<string> */
    public const QA_EMAILS = [
        self::EMAIL_PLAN_GRACE,
        self::EMAIL_LOCKED,
        // Legacy emails from AI-expiry QA seeds — still cleaned by removeAll().
        'qa-ai-expired@theralink.test',
        'qa-both-expired@theralink.test',
    ];

    /**
     * @return list<array{email: string, password: string, state: string, expected: string}>
     */
    public function seedAll(): array
    {
        $plan = $this->resolvePlan();
        $now = now();

        return [
            $this->seedAccount(
                email: self::EMAIL_PLAN_GRACE,
                firstName: 'QA',
                lastName: 'Plan Grace',
                licenseSuffix: 'PLAN-GR',
                plan: $plan,
                subscriptionEndsAt: $now->copy()->subDay(),
                stateLabel: 'Plan expired · post-expiry grace (day 1)',
                expectedBehavior: 'Plan grace popup only. Full panel access — not locked.',
            ),
            $this->seedAccount(
                email: self::EMAIL_LOCKED,
                firstName: 'QA',
                lastName: 'Locked',
                licenseSuffix: 'LOCKED',
                plan: $plan,
                subscriptionEndsAt: $now->copy()->subDays(5),
                stateLabel: 'Plan locked (grace window elapsed)',
                expectedBehavior: 'Hard lockout — Subscription + Settings + logout only. No popup.',
            ),
        ];
    }

    public function removeAll(): int
    {
        $deleted = 0;

        foreach (self::QA_EMAILS as $email) {
            $user = User::withTrashed()->where('email', $email)->first();

            if ($user === null) {
                continue;
            }

            $user->forceDelete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * @return array{email: string, password: string, state: string, expected: string}
     */
    private function seedAccount(
        string $email,
        string $firstName,
        string $lastName,
        string $licenseSuffix,
        SubscriptionPlan $plan,
        Carbon $subscriptionEndsAt,
        string $stateLabel,
        string $expectedBehavior,
    ): array {
        $attributes = [
            ...User::factory()->therapist()->raw([
                'first_name' => $firstName,
                'middle_name' => null,
                'last_name' => $lastName,
                'email' => $email,
            ]),
            'password' => Hash::make(self::QA_PASSWORD),
            'is_active' => true,
        ];

        $user = User::withTrashed()->where('email', $email)->first();

        if ($user !== null) {
            if ($user->trashed()) {
                $user->restore();
            }

            $user->fill($attributes)->save();
        } else {
            $user = User::query()->create(array_merge(['email' => $email], $attributes));
        }

        $profile = TherapistProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'type' => TherapistType::PhysicalTherapist,
                'license_nb' => 'QA-'.$licenseSuffix,
                'clinic_address' => 'QA expiry manual test clinic',
            ],
        );

        $this->ensurePlanSubscription($profile, $user, $plan);
        $profile->forceFill([
            'subscription_ends_at' => $subscriptionEndsAt,
            'plan_expiry_popup_acknowledged_at' => null,
        ])->save();

        return [
            'email' => $email,
            'password' => self::QA_PASSWORD,
            'state' => $stateLabel,
            'expected' => $expectedBehavior,
        ];
    }

    private function resolvePlan(): SubscriptionPlan
    {
        $plan = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($plan !== null) {
            return $plan;
        }

        return SubscriptionPlan::query()->create([
            'name' => 'QA Starter',
            'price' => 15.00,
            'max_patients' => 50,
            'max_storage_mb' => 1024,
            'desc' => 'QA fallback plan',
            'is_active' => true,
            'has_1_month' => true,
            'has_3_month' => false,
            'has_6_month' => false,
            'has_12_month' => false,
        ]);
    }

    private function ensurePlanSubscription(TherapistProfile $profile, User $user, SubscriptionPlan $plan): void
    {
        $repository = app(ISubscriptionRepository::class);
        $subscription = $repository->findLatestPlanSubscriptionForTherapist((int) $user->id);

        if ($subscription === null) {
            app(AssignPlanSubscriptionToTherapistAction::class)->execute(
                new AssignPlanSubscriptionData(
                    therapistProfileId: (int) $profile->id,
                    therapistUserId: (int) $user->id,
                    planId: (int) $plan->id,
                    durationMonths: 1,
                ),
            );

            return;
        }

        Subscription::query()
            ->where('therapist_id', $user->id)
            ->where('id', $subscription->id)
            ->update([
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'cancelled_at' => null,
            ]);
    }

    public static function assertEnvironmentAllowed(): bool
    {
        return app()->environment(['local', 'testing', 'staging']);
    }

    public static function environmentBlockMessage(): string
    {
        return 'theralink:seed-expiry-qa-accounts is disabled outside local, testing, and staging environments.';
    }
}
