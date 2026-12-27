<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * (Re)seed therapists + patients with random plans and full filter coverage.
 *
 * Wipes prior filterseed-* rows, then creates:
 * - 10 therapists — random Starter/Basic plan, active/suspended mix, varied subscription end dates
 * - 50 patients   — all 4 Case × Account combos (open/closed × active/disabled)
 *
 * php artisan db:seed --class=FilterTestDataSeeder
 */
class FilterTestDataSeeder extends Seeder
{
    public const int THERAPIST_COUNT = 10;

    public const int PATIENT_COUNT = 50;

    public const string THERAPIST_EMAIL_PREFIX = 'filterseed-therapist-';

    public const string PATIENT_EMAIL_PREFIX = 'filterseed-patient-';

    /** @var list<string> */
    private const PATIENT_BUCKETS = [
        'open_active',
        'open_disabled',
        'closed_active',
        'closed_disabled',
    ];

    public function run(): void
    {
        $this->call(SubscriptionPlanSeeder::class);

        $plans = SubscriptionPlan::query()
            ->whereIn('name', ['Starter', 'Basic'])
            ->get()
            ->keyBy('name');

        if ($plans->isEmpty()) {
            $this->command?->error('Subscription plans not found. Run SubscriptionPlanSeeder first.');

            return;
        }

        DB::transaction(function () use ($plans): void {
            $this->purgeFilterSeedData();

            $therapistUserIds = $this->seedTherapists($plans);
            $this->seedPatients($therapistUserIds);
        });

        AdminPatientListCacheInvalidator::forget();
        Cache::forget('admin:storage:stats');

        $this->printSummary();
    }

    private function purgeFilterSeedData(): void
    {
        $patientUserIds = User::query()
            ->withTrashed()
            ->where('email', 'like', self::PATIENT_EMAIL_PREFIX.'%')
            ->pluck('id');

        if ($patientUserIds->isNotEmpty()) {
            Injury::query()->whereIn('user_id', $patientUserIds)->delete();
            Patient::query()->whereIn('user_id', $patientUserIds)->forceDelete();
            User::query()->whereIn('id', $patientUserIds)->forceDelete();
        }

        $therapistUserIds = User::query()
            ->withTrashed()
            ->where('email', 'like', self::THERAPIST_EMAIL_PREFIX.'%')
            ->pluck('id');

        if ($therapistUserIds->isNotEmpty()) {
            Subscription::query()->whereIn('therapist_id', $therapistUserIds)->delete();
            TherapistProfile::query()->whereIn('user_id', $therapistUserIds)->delete();
            User::query()->whereIn('id', $therapistUserIds)->forceDelete();
        }
    }

    /**
     * @param  Collection<string, SubscriptionPlan>  $plans
     * @return list<int>
     */
    private function seedTherapists(Collection $plans): array
    {
        $assignAction = app(TherapistSubscriptionAssignmentService::class);
        $planPool = $plans->values();
        $endingOffsets = ['today', 'week', 'month', 'far', 'far', 'far', 'far', 'far', 'far', 'far'];
        shuffle($endingOffsets);

        $ids = [];

        for ($i = 1; $i <= self::THERAPIST_COUNT; $i++) {
            $suffix = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $email = self::THERAPIST_EMAIL_PREFIX.$suffix.'@example.test';
            $plan = $planPool->random();
            $durationMonths = fake()->randomElement([1, 3, 6, 12]);

            $user = User::factory()->therapist()->create([
                'first_name' => 'FilterTherapist',
                'last_name' => $suffix,
                'middle_name' => null,
                'email' => $email,
                'is_active' => fake()->boolean(75),
            ]);

            $profile = TherapistProfile::factory()->create([
                'user_id' => $user->id,
                'license_nb' => 'FILTER-LIC-'.$suffix,
                'clinic_address' => 'Filter test clinic '.$suffix,
            ]);

            $assignAction->execute(new AssignPlanSubscriptionData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $user->id,
                planId: (int) $plan->id,
                durationMonths: $durationMonths,
            ));

            $profile->refresh();
            $profile->forceFill([
                'subscription_ends_at' => $this->subscriptionEndsAtForBucket($endingOffsets[$i - 1]),
            ])->save();

            $ids[] = (int) $user->id;
        }

        return $ids;
    }

    private function subscriptionEndsAtForBucket(string $bucket): Carbon
    {
        return match ($bucket) {
            'today' => now()->addHours(fake()->numberBetween(2, 20)),
            'week' => now()->addDays(fake()->numberBetween(2, 6)),
            'month' => now()->addDays(fake()->numberBetween(8, 25)),
            default => now()->addMonths(fake()->numberBetween(2, 14)),
        };
    }

    /**
     * @param  list<int>  $therapistUserIds
     */
    private function seedPatients(array $therapistUserIds): void
    {
        $buckets = $this->patientBucketSequence();
        shuffle($therapistUserIds);

        foreach ($buckets as $index => $bucket) {
            $i = $index + 1;
            $suffix = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $email = self::PATIENT_EMAIL_PREFIX.$suffix.'@example.test';
            $therapistUserId = $therapistUserIds[$index % count($therapistUserIds)];

            [$accountActive, $hasOpenCase] = match ($bucket) {
                'open_active' => [true, true],
                'open_disabled' => [false, true],
                'closed_active' => [true, false],
                'closed_disabled' => [false, false],
            };

            $user = User::factory()->patient()->create([
                'first_name' => 'FilterPatient',
                'last_name' => $suffix,
                'middle_name' => null,
                'email' => $email,
                'phone' => '+9617'.str_pad((string) (7100000 + $i), 7, '0', STR_PAD_LEFT),
                'is_active' => $accountActive,
            ]);

            $patient = Patient::factory()->create([
                'user_id' => $user->id,
                'therapist_id' => $therapistUserId,
                'file_no' => 'FILTER-P-'.$suffix,
            ]);

            if ($hasOpenCase) {
                Injury::factory()->forPatient($patient)->create(['status' => 'active']);
            } elseif (fake()->boolean(60)) {
                Injury::factory()->forPatient($patient)->closed()->create();
            }
        }
    }

    /**
     * 50 patients — equal buckets, shuffled order.
     *
     * @return list<string>
     */
    private function patientBucketSequence(): array
    {
        $perBucket = intdiv(self::PATIENT_COUNT, count(self::PATIENT_BUCKETS));
        $remainder = self::PATIENT_COUNT % count(self::PATIENT_BUCKETS);

        $sequence = [];

        foreach (self::PATIENT_BUCKETS as $bucket) {
            $count = $perBucket + ($remainder-- > 0 ? 1 : 0);

            for ($n = 0; $n < $count; $n++) {
                $sequence[] = $bucket;
            }
        }

        shuffle($sequence);

        return $sequence;
    }

    private function printSummary(): void
    {
        $patientQuery = User::query()->where('email', 'like', self::PATIENT_EMAIL_PREFIX.'%');
        $patientIds = $patientQuery->pluck('id');

        $openCases = Injury::query()
            ->whereIn('user_id', $patientIds)
            ->where('status', 'active')
            ->distinct('user_id')
            ->count('user_id');

        $therapistQuery = User::query()->where('email', 'like', self::THERAPIST_EMAIL_PREFIX.'%');

        $this->command?->info('Filter test data rebuilt (filterseed-* wiped and re-seeded).');
        $this->command?->line('  Login password for all: password');
        $this->command?->line('  Therapists: '.self::THERAPIST_EMAIL_PREFIX.'01..10@example.test');
        $this->command?->line('  Patients:   '.self::PATIENT_EMAIL_PREFIX.'001..050@example.test');
        $this->command?->table(
            ['Metric', 'Count'],
            [
                ['Therapists (total)', (string) $therapistQuery->count()],
                ['Therapists active', (string) $therapistQuery->clone()->where('is_active', true)->count()],
                ['Therapists suspended', (string) $therapistQuery->clone()->where('is_active', false)->count()],
                ['Patients (total)', (string) $patientQuery->count()],
                ['Patients active account', (string) $patientQuery->clone()->where('is_active', true)->count()],
                ['Patients disabled account', (string) $patientQuery->clone()->where('is_active', false)->count()],
                ['Patients open case', (string) $openCases],
                ['Patients closed case', (string) max(0, $patientQuery->count() - $openCases)],
            ],
        );
    }
}
