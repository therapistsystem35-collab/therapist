<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\AdminAnalytics\Services\AdminAnalyticsService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Platform-wide demo data for the Admin Analytics page.
 *
 * php artisan db:seed --class=DemoAdminAnalyticsSeeder
 */
class DemoAdminAnalyticsSeeder extends Seeder
{
    private const string MARKER_PREFIX = 'demo-admin-analytics-';

    private const int THERAPIST_COUNT = 8;

    private const int PATIENT_COUNT = 20;

    private const int PAID_PAYMENT_COUNT = 8;

    public function run(): void
    {
        if (User::query()->where('email', 'like', self::MARKER_PREFIX.'%')->exists()) {
            $this->command?->info('Demo admin analytics data already seeded — skipping.');

            return;
        }

        $plan = SubscriptionPlan::query()->first()
            ?? SubscriptionPlan::query()->create([
                'name' => 'Demo Analytics Professional',
                'price' => 79.00,
                'max_patients' => 150,
                'max_storage_mb' => 5120,
                'desc' => 'Seeded for admin analytics charts.',
                'is_active' => true,
                'has_1_month' => true,
                'has_3_month' => true,
                'has_6_month' => true,
                'has_12_month' => true,
            ]);

        $therapistUsers = $this->seedTherapists();
        $this->seedPatients($therapistUsers);
        $this->seedSubscriptionsAndPayments($therapistUsers, $plan);

        $this->forgetAnalyticsCaches();

        $this->command?->info('Seeded admin analytics demo data ('.self::THERAPIST_COUNT.' therapists, '.self::PATIENT_COUNT.' patients, '.self::PAID_PAYMENT_COUNT.' paid payments).');
    }

    /**
     * @return list<User>
     */
    private function seedTherapists(): array
    {
        $users = [];

        for ($i = 0; $i < self::THERAPIST_COUNT; $i++) {
            $createdAt = now()->subDays(random_int(5, 90));

            $user = User::query()->create([
                'first_name' => 'Analytics',
                'middle_name' => null,
                'last_name' => 'Therapist '.($i + 1),
                'email' => self::MARKER_PREFIX.'therapist-'.($i + 1).'@example.com',
                'phone' => '+9617'.str_pad((string) (8200000 + $i), 7, '0', STR_PAD_LEFT),
                'date_of_birth' => '1988-06-15',
                'gender' => 'male',
                'password' => 'password',
                'role' => 'therapist',
                'is_active' => $i !== 7,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $storagePercent = match (true) {
                $i === 0 => 0.96,
                $i === 1 => 0.84,
                default => random_int(10, 55) / 100,
            };

            $maxStorageMb = 5120;
            $usedBytes = (int) round($maxStorageMb * 1024 * 1024 * $storagePercent);

            $subscriptionEndsAt = match (true) {
                $i === 2 => now()->addDays(12),
                $i === 3 => now()->addDays(24),
                default => now()->addMonths(random_int(2, 8)),
            };

            TherapistProfile::query()->create([
                'user_id' => $user->id,
                'type' => TherapistType::PhysicalTherapist,
                'license_nb' => 'DEMO-ANALYTICS-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'clinic_address' => 'Demo analytics clinic #'.($i + 1),
                'max_storage' => $maxStorageMb,
                'storage_used_bytes' => $usedBytes,
                'subscription_ends_at' => $subscriptionEndsAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $users[] = $user;
        }

        return $users;
    }

    /**
     * @param  list<User>  $therapistUsers
     */
    private function seedPatients(array $therapistUsers): void
    {
        for ($i = 0; $i < self::PATIENT_COUNT; $i++) {
            $createdAt = now()->subDays(random_int(3, 75));
            $therapist = $therapistUsers[$i % count($therapistUsers)];

            $patientUser = User::query()->create([
                'first_name' => 'Analytics',
                'middle_name' => null,
                'last_name' => 'Patient '.($i + 1),
                'email' => self::MARKER_PREFIX.'patient-'.($i + 1).'@example.com',
                'phone' => '+9617'.str_pad((string) (8300000 + $i), 7, '0', STR_PAD_LEFT),
                'date_of_birth' => fake()->dateTimeBetween('-55 years', '-22 years')->format('Y-m-d'),
                'gender' => $i % 2 === 0 ? 'female' : 'male',
                'password' => 'password',
                'role' => 'patient',
                'is_active' => true,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            Patient::query()->create([
                'user_id' => $patientUser->id,
                'therapist_id' => $therapist->id,
                'file_no' => 'DEMO-AA-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'first_visit_date' => $createdAt->toDateString(),
                'is_active' => true,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }

    /**
     * @param  list<User>  $therapistUsers
     */
    private function seedSubscriptionsAndPayments(array $therapistUsers, SubscriptionPlan $plan): void
    {
        $statuses = [
            SubscriptionStatus::Active,
            SubscriptionStatus::Active,
            SubscriptionStatus::Expired,
            SubscriptionStatus::Cancelled,
        ];

        foreach ($therapistUsers as $index => $therapist) {
            $status = $statuses[$index % count($statuses)];

            $subscription = Subscription::query()->create([
                'therapist_id' => $therapist->id,
                'plan_id' => $plan->id,
                'duration' => 3,
                'total_price' => 237.00,
                'status' => $status,
                'cancelled_at' => $status === SubscriptionStatus::Cancelled ? now()->subWeek() : null,
                'created_at' => now()->subMonths(random_int(1, 6)),
            ]);

            if ($index < 3) {
                $paymentCount = $index === 0 ? 3 : 1;

                for ($p = 0; $p < $paymentCount; $p++) {
                    Payment::query()->create([
                        'subscription_id' => $subscription->id,
                        'amount' => 79.00,
                        'currency' => 'USD',
                        'payment_provider' => 'demo',
                        'transaction_id' => 'demo-analytics-'.Str::uuid()->toString(),
                        'status' => PaymentStatus::Paid,
                        'paid_at' => now()->subMonths($p + 1),
                        'invoice_number' => 'INV-ANALYTICS-'.str_pad((string) ($index * 3 + $p + 1), 4, '0', STR_PAD_LEFT),
                    ]);
                }
            }
        }

        $remainingPayments = self::PAID_PAYMENT_COUNT - Payment::query()
            ->where('transaction_id', 'like', 'demo-analytics-%')
            ->count();

        if ($remainingPayments > 0 && isset($therapistUsers[0])) {
            $baseSubscription = Subscription::query()
                ->where('therapist_id', $therapistUsers[0]->id)
                ->first();

            if ($baseSubscription !== null) {
                for ($i = 0; $i < $remainingPayments; $i++) {
                    Payment::query()->create([
                        'subscription_id' => $baseSubscription->id,
                        'amount' => 49.00 + $i,
                        'currency' => 'USD',
                        'payment_provider' => 'demo',
                        'transaction_id' => 'demo-analytics-'.Str::uuid()->toString(),
                        'status' => PaymentStatus::Paid,
                        'paid_at' => now()->subDays($i + 2),
                        'invoice_number' => 'INV-ANALYTICS-EXTRA-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    ]);
                }
            }
        }
    }

    private function forgetAnalyticsCaches(): void
    {
        Cache::forget(AdminAnalyticsService::CACHE_PREFIX.':subscriptions');
        Cache::forget(AdminAnalyticsService::CACHE_PREFIX.':revenue:availability');
        Cache::forget(AdminAnalyticsService::CACHE_PREFIX.':limits:10');
        Cache::forget('admin:storage:stats');
    }
}
