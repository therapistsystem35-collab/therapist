<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class DemoAdminSeeder extends Seeder
{
    /** @var array<string, array{first_name: string, last_name: string, license: string, storage_gb: float}> */
    private const EXTRA_THERAPISTS = [
        'ali@example.com' => [
            'first_name' => 'Ali',
            'last_name' => 'Hassan',
            'license' => 'DEMO-LIC-002',
            'storage_gb' => 3.0,
        ],
        'angelo54@example.net' => [
            'first_name' => 'Angelo',
            'last_name' => 'Martinez',
            'license' => 'DEMO-LIC-003',
            'storage_gb' => 4.0,
        ],
        'itorp@example.com' => [
            'first_name' => 'Itorp',
            'last_name' => 'Chen',
            'license' => 'DEMO-LIC-004',
            'storage_gb' => 4.6,
        ],
    ];

    private const int QUOTA_MB = 5120;

    public function run(): void
    {
        $this->seedExtraTherapists();
        $this->seedPhysioStorageUsage();
        $this->seedPlanDiscount();
        $this->seedTherapistQuotaAndValidity();
    }

    private function seedExtraTherapists(): void
    {
        foreach (self::EXTRA_THERAPISTS as $email => $data) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            $user = User::query()->create([
                'first_name' => $data['first_name'],
                'middle_name' => null,
                'last_name' => $data['last_name'],
                'email' => $email,
                'phone' => '+9617'.str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT),
                'date_of_birth' => '1985-01-15',
                'gender' => 'male',
                'password' => 'password',
                'role' => 'therapist',
                'is_active' => true,
            ]);

            $usedBytes = (int) round($data['storage_gb'] * 1024 * 1024 * 1024);

            TherapistProfile::query()->create([
                'user_id' => $user->id,
                'type' => TherapistType::PhysicalTherapist,
                'license_nb' => $data['license'],
                'clinic_address' => 'Demo clinic — '.$data['first_name'],
                'max_storage' => self::QUOTA_MB,
                'storage_used_bytes' => $usedBytes,
            ]);
        }
    }

    private function seedPhysioStorageUsage(): void
    {
        $physio = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        $profile = $physio?->therapistProfile;

        if ($profile === null) {
            return;
        }

        if ((int) $profile->storage_used_bytes > 0) {
            return;
        }

        $usedBytes = (int) round(2.0 * 1024 * 1024 * 1024);

        $profile->update([
            'max_storage' => self::QUOTA_MB,
            'storage_used_bytes' => $usedBytes,
        ]);

        Cache::forget("therapist:{$profile->id}:storage_used_bytes");
        Cache::forget('admin:storage:stats');
    }

    private function seedPlanDiscount(): void
    {
        $plan = SubscriptionPlan::query()
            ->where('name', SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_PLAN_NAME)
            ->first();

        if ($plan === null) {
            return;
        }

        DiscountSubscriptionPlan::query()->firstOrCreate(
            ['subscription_plan_id' => $plan->id],
            [
                'has_1_month' => true,
                'has_3_month' => true,
                'has_6_month' => false,
                'has_12_month' => true,
                'is_active' => true,
                'expiry_date' => now()->addMonths(3)->toDateString(),
                'discount_type' => DiscountType::Percentage->value,
                'discount_value' => '15.00',
            ],
        );
    }

    private function seedTherapistQuotaAndValidity(): void
    {
        $physio = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        $profile = $physio?->therapistProfile;

        if ($physio === null || $profile === null) {
            return;
        }

        QuotaLimit::query()->firstOrCreate(
            [
                'therapist_id' => $physio->id,
                'type' => QuotaLimitType::Patients->value,
            ],
            [
                'number' => 120,
                'note' => 'Demo patient quota extension.',
            ],
        );

        if (AddValidityDay::query()->where('therapist_id', $physio->id)->exists()) {
            return;
        }

        $fromDate = now()->subWeek();
        $days = 14;

        AddValidityDay::query()->create([
            'therapist_id' => $physio->id,
            'therapist_profile_id' => $profile->id,
            'days' => $days,
            'from_date' => $fromDate,
            'to_date' => $fromDate->copy()->addDays($days),
            'notes' => 'Demo validity extension for trial period.',
        ]);
    }
}
