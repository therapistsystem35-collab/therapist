<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Actions\AssignUserRoleAction;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTherapistAccountSeeder extends Seeder
{
    public const DEMO_THERAPIST_EMAIL = 'physio@example.com';

    /**
     * Seed the default physio therapist account, profile, and 12-month subscription.
     *
     * Requires {@see SubscriptionPlanSeeder} to run first.
     */
    public function run(): void
    {
        $plan = SubscriptionPlan::query()
            ->where('name', SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_PLAN_NAME)
            ->first();

        if ($plan === null) {
            $this->command?->warn(
                'Default subscription plan "'.SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_PLAN_NAME.'" not found. Run SubscriptionPlanSeeder first.',
            );

            return;
        }

        $therapist = User::query()->updateOrCreate(
            ['email' => self::DEMO_THERAPIST_EMAIL],
            [
                'first_name' => 'Physio',
                'middle_name' => null,
                'last_name' => 'Demo',
                'phone' => '+96171000000',
                'date_of_birth' => '1985-05-20',
                'gender' => 'male',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
            ],
        );

        app(AssignUserRoleAction::class)->execute($therapist, UserRole::Therapist);

        $profile = TherapistProfile::query()->firstOrCreate(
            ['user_id' => $therapist->id],
            [
                'type' => TherapistType::PhysicalTherapist,
                'license_nb' => 'DEMO-LIC-001',
                'clinic_address' => 'Demo clinic address',
            ],
        );

        TherapistLocation::query()->firstOrCreate(
            [
                'therapist_profile_id' => $profile->id,
                'name' => 'Main Clinic',
            ],
            [
                'address' => 'Demo clinic address',
                'phone' => '+96171000000',
                'is_default' => true,
            ],
        );

        $subscriptionRepository = app(ISubscriptionRepository::class);

        $latestSubscription = $subscriptionRepository->findLatestPlanSubscriptionForTherapist((int) $therapist->id);

        if ($latestSubscription === null
            || (int) $latestSubscription->duration !== SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_DURATION_MONTHS
            || $profile->subscription_ends_at === null
            || $profile->subscription_ends_at->isPast()
        ) {
            app(AssignPlanSubscriptionToTherapistAction::class)->execute(
                new AssignPlanSubscriptionData(
                    therapistProfileId: (int) $profile->id,
                    therapistUserId: (int) $therapist->id,
                    planId: (int) $plan->id,
                    durationMonths: SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_DURATION_MONTHS,
                ),
            );
        }

        $this->command?->info('Seeded demo physio account: '.self::DEMO_THERAPIST_EMAIL.' (password: password, plan: '.$plan->name.', duration: '.SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_DURATION_MONTHS.' months).');
    }
}
