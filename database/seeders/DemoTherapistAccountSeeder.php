<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

class DemoTherapistAccountSeeder extends Seeder
{
    public const DEMO_THERAPIST_EMAIL = 'physio@example.com';

    /**
     * Seed the default physio therapist account, profile, and starter subscription.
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

        $therapist = User::firstOrCreate(
            ['email' => self::DEMO_THERAPIST_EMAIL],
            User::factory()->therapist()->raw([
                'first_name' => 'Physio',
                'middle_name' => null,
                'last_name' => 'Demo',
                'email' => self::DEMO_THERAPIST_EMAIL,
            ]),
        );

        $profile = TherapistProfile::query()->firstOrCreate(
            ['user_id' => $therapist->id],
            [
                'type' => TherapistType::PhysicalTherapist,
                'license_nb' => 'DEMO-LIC-001',
                'clinic_address' => 'Demo clinic address',
            ],
        );

        $subscriptionRepository = app(ISubscriptionRepository::class);

        if ($subscriptionRepository->findLatestPlanSubscriptionForTherapist((int) $therapist->id) !== null) {
            return;
        }

        app(AssignPlanSubscriptionToTherapistAction::class)->execute(
            new AssignPlanSubscriptionData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $therapist->id,
                planId: (int) $plan->id,
                durationMonths: SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_DURATION_MONTHS,
            ),
        );
    }
}
