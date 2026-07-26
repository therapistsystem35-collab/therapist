<?php

declare(strict_types=1);

namespace App\Console\Support;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\AddonPayment;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\ExpiryNoticeService;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

final class ExpiryQaAccountProvisioner
{
    public const QA_PASSWORD = 'password';

    public const EMAIL_AI_EXPIRED = 'qa-ai-expired@theralink.test';

    public const EMAIL_PLAN_GRACE = 'qa-plan-expired@theralink.test';

    public const EMAIL_BOTH_EXPIRED = 'qa-both-expired@theralink.test';

    public const EMAIL_LOCKED = 'qa-locked@theralink.test';

    /** @var list<string> */
    public const QA_EMAILS = [
        self::EMAIL_AI_EXPIRED,
        self::EMAIL_PLAN_GRACE,
        self::EMAIL_BOTH_EXPIRED,
        self::EMAIL_LOCKED,
    ];

    /**
     * @return list<array{email: string, password: string, state: string, expected: string}>
     */
    public function seedAll(): array
    {
        $plan = $this->resolvePlan();
        $catalog = $this->resolveAiCatalog();
        $now = now();

        return [
            $this->seedAccount(
                email: self::EMAIL_AI_EXPIRED,
                firstName: 'QA',
                lastName: 'AI Expired',
                licenseSuffix: 'AI-EXP',
                plan: $plan,
                subscriptionEndsAt: $now->copy()->addMonths(3),
                addonMode: 'expired',
                catalog: $catalog,
                stateLabel: 'AI expired · plan active',
                expectedBehavior: 'AI-expired popup only. Full panel access.',
            ),
            $this->seedAccount(
                email: self::EMAIL_PLAN_GRACE,
                firstName: 'QA',
                lastName: 'Plan Grace',
                licenseSuffix: 'PLAN-GR',
                plan: $plan,
                subscriptionEndsAt: $now->copy()->subDay(),
                addonMode: 'none',
                catalog: $catalog,
                stateLabel: 'Plan expired · post-expiry grace (day 1)',
                expectedBehavior: 'Plan grace popup only. Full panel access — not locked.',
            ),
            $this->seedAccount(
                email: self::EMAIL_BOTH_EXPIRED,
                firstName: 'QA',
                lastName: 'Both Expired',
                licenseSuffix: 'BOTH-EX',
                plan: $plan,
                subscriptionEndsAt: $now->copy()->subDay(),
                addonMode: 'expired',
                catalog: $catalog,
                stateLabel: 'Plan grace + AI expired',
                expectedBehavior: 'One combined popup (plan grace + AI). Full panel access.',
            ),
            $this->seedAccount(
                email: self::EMAIL_LOCKED,
                firstName: 'QA',
                lastName: 'Locked',
                licenseSuffix: 'LOCKED',
                plan: $plan,
                subscriptionEndsAt: $now->copy()->subDays(5),
                addonMode: 'none',
                catalog: $catalog,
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
        string $addonMode,
        AddonCatalog $catalog,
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

        $this->applyAddonState((int) $user->id, $addonMode, $catalog, $subscriptionEndsAt);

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

    private function resolveAiCatalog(): AddonCatalog
    {
        return AddonCatalog::query()->updateOrCreate(
            ['addon_key' => ExpiryNoticeService::AI_ADDON_KEY],
            ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
        );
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

    private function applyAddonState(
        int $therapistUserId,
        string $mode,
        AddonCatalog $catalog,
        Carbon $planSubscriptionEndsAt,
    ): void {
        if ($mode === 'none') {
            TherapistAddon::query()
                ->where('therapist_id', $therapistUserId)
                ->where('addon_catalog_id', $catalog->id)
                ->each(function (TherapistAddon $addon): void {
                    AddonPayment::query()->where('therapist_addon_id', $addon->id)->delete();
                    $addon->delete();
                });

            return;
        }

        $periodEndsAt = $planSubscriptionEndsAt->copy()->isFuture()
            ? now()->subDays(2)
            : $planSubscriptionEndsAt->copy()->subDay();

        TherapistAddon::query()
            ->where('therapist_id', $therapistUserId)
            ->where('addon_catalog_id', $catalog->id)
            ->each(function (TherapistAddon $existing): void {
                AddonPayment::query()->where('therapist_addon_id', $existing->id)->delete();
                $existing->delete();
            });

        $addon = TherapistAddon::query()->create([
            'therapist_id' => $therapistUserId,
            'addon_catalog_id' => $catalog->id,
            'status' => AddonStatus::Expired,
            'auto_renew' => false,
            'started_at' => $periodEndsAt->copy()->subMonth(),
            'current_period_ends_at' => $periodEndsAt,
            'cancelled_at' => null,
            'activated_by' => $therapistUserId,
            'expiry_popup_acknowledged_at' => null,
        ]);

        AddonPayment::query()->create([
            'therapist_addon_id' => $addon->id,
            'amount' => (float) $catalog->price,
            'currency' => 'USD',
            'payment_provider' => 'manual',
            'status' => PaymentStatus::Paid,
            'paid_at' => $periodEndsAt->copy()->subMonth(),
            'notes' => 'QA expiry manual seed',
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
