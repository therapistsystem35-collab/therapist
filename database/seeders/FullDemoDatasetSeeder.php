<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use App\Domains\Analytics\Admin\Support\AdminDashboardCache;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Repositories\PatientFileNoRepository;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opt-in full demo dataset for local/QA. NOT part of DatabaseSeeder unless SEED_FULL_DEMO=true.
 *
 * Smoke:
 *   FULL_DEMO_SCALE=smoke docker compose exec app php artisan db:seed --class=FullDemoDatasetSeeder
 *
 * Full:
 *   docker compose exec app php artisan db:seed --class=FullDemoDatasetSeeder
 *
 * Note: Admin Analytics revenue charts remain "coming soon" even when ≥5 paid payments
 * unlock the revenue GATE — charts are intentionally placeholder until Billing ships.
 */
class FullDemoDatasetSeeder extends Seeder
{
    private FullDemoScale $scale;

    private string $passwordHash = '';

    private PatientFileNoRepository $patientFileNoRepository;

    /** @var array<string, TransactionCategory> */
    private array $categories = [];

    /** @var list<SubscriptionPlan> */
    private array $plans = [];

    private int $therapistsCreated = 0;

    private int $patientsCreated = 0;

    private int $casesCreated = 0;

    private int $sessionsCreated = 0;

    private int $appointmentsCreated = 0;

    private int $transactionsCreated = 0;

    private int $notificationsCreated = 0;

    private int $paymentsCreated = 0;

    private int $fileUsageCreated = 0;

    private int $phoneSeq = 0;

    public function run(): void
    {
        ini_set('memory_limit', '1024M');

        Mail::fake();
        NotificationFacade::fake();

        $this->scale = FullDemoScale::fromEnvironment();
        $this->patientFileNoRepository = app(PatientFileNoRepository::class);
        $this->passwordHash = Hash::make('password');

        $startedAt = microtime(true);

        $this->command?->info(sprintf(
            'FullDemoDatasetSeeder [%s]: %d therapists, %d patients (physio target %d)%s',
            $this->scale->label,
            $this->scale->therapistCount,
            $this->scale->patientCount,
            $this->scale->physioPatientTarget,
            $this->scale->force ? ' [FORCE]' : '',
        ));
        $this->command?->warn('Outbound Mail/Notification faked — in-app notifications inserted directly.');
        $this->command?->warn('Admin Analytics revenue charts remain "coming soon" even with paid payments.');

        (new AdminSettingSeeder)->run();
        (new TransactionCategorySeeder)->run();
        (new SubscriptionPlanSeeder)->run();

        $this->categories = $this->resolveCategories();
        $this->plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('id')->get()->all();

        if ($this->plans === [] || $this->categories === []) {
            $this->command?->error('Missing subscription plans or transaction categories. Aborting.');

            return;
        }

        if ($this->scale->force) {
            $this->wipeMarkerData();
        } elseif ($this->markerTherapistCount() >= max(0, $this->scale->therapistCount - 1)) {
            $this->command?->info('Full-demo marker therapists already present — ensuring canonical accounts only. Set FULL_DEMO_FORCE=1 to reseed.');
            $this->ensureCanonicalAccounts();
            $this->printSummary($startedAt);

            return;
        }

        $this->ensureCanonicalAccounts();

        $therapists = $this->seedTherapists();
        $physio = $therapists[0];

        $this->seedSubscriptionsAndPayments($therapists);

        $patientBuckets = $this->distributePatients(count($therapists));
        $exerciseIdsByTherapist = $this->seedExercisesForTherapists($therapists);

        foreach ($therapists as $index => $therapist) {
            $target = $patientBuckets[$index] ?? 0;

            if ($target <= 0) {
                continue;
            }

            try {
                DB::transaction(function () use ($therapist, $target, $exerciseIdsByTherapist, $physio): void {
                    $this->seedPatientsForTherapist(
                        $therapist,
                        $target,
                        $exerciseIdsByTherapist[(int) $therapist->id] ?? [],
                        (int) $physio->id === (int) $therapist->id,
                    );
                });
            } catch (Throwable $e) {
                $this->command?->warn("Therapist {$therapist->email} patient seed failed: {$e->getMessage()}");
            }
        }

        $this->seedGuestAppointments($therapists);
        $this->seedFinanceTransactions($therapists);
        $this->seedInAppNotifications($therapists, $physio);
        $this->seedFileUsage($therapists);
        $this->forgetCaches();

        $this->printSummary($startedAt);
    }

    private function ensureCanonicalAccounts(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'first_name' => 'Admin',
                'middle_name' => null,
                'last_name' => 'User',
                'phone' => '+96170000000',
                'date_of_birth' => '1980-01-01',
                'gender' => 'male',
                'password' => 'password',
                'is_active' => true,
            ],
        );
        User::query()->where('email', 'admin@example.com')->update(['role' => UserRole::Admin->value]);

        $physio = User::query()->updateOrCreate(
            ['email' => DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL],
            [
                'first_name' => 'Physio',
                'middle_name' => null,
                'last_name' => 'Demo',
                'phone' => '+96171000000',
                'date_of_birth' => '1985-05-20',
                'gender' => 'male',
                'password' => 'password',
                'is_active' => true,
            ],
        );
        User::query()->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->update(['role' => UserRole::Therapist->value]);

        TherapistProfile::query()->firstOrCreate(
            ['user_id' => $physio->id],
            [
                'type' => TherapistType::PhysicalTherapist,
                'license_nb' => 'DEMO-LIC-001',
                'clinic_address' => 'Demo clinic address',
                'max_patients' => 500,
                'max_storage' => 10240,
            ],
        );

        $claimedAt = Carbon::parse('2026-02-15 10:00:00');
        $portalAt = Carbon::parse('2026-02-15 10:05:00');

        $patientUser = User::query()->updateOrCreate(
            ['email' => PatientSeeder::DEMO_PATIENT_EMAIL],
            [
                'first_name' => 'Sarah',
                'middle_name' => null,
                'last_name' => 'Demo',
                'phone' => '+96170000001',
                'date_of_birth' => '1992-06-15',
                'gender' => 'female',
                'password' => 'password',
                'is_active' => true,
                'account_claimed_at' => $claimedAt,
                'portal_enabled_at' => $portalAt,
            ],
        );
        User::query()->where('email', PatientSeeder::DEMO_PATIENT_EMAIL)->update([
            'role' => UserRole::Patient->value,
            'account_claimed_at' => $claimedAt,
            'portal_enabled_at' => $portalAt,
        ]);

        Patient::query()->firstOrCreate(
            ['user_id' => $patientUser->id, 'therapist_id' => $physio->id],
            [
                'file_no' => 'DEMO-P001',
                'first_visit_date' => Carbon::parse('2026-01-20')->toDateString(),
                'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            ],
        );

        $this->ensurePhysioSubscription($physio);
    }

    private function ensurePhysioSubscription(User $physio): void
    {
        $existing = Subscription::query()
            ->where('therapist_id', $physio->id)
            ->where('status', SubscriptionStatus::Active)
            ->exists();

        if ($existing) {
            return;
        }

        $plan = $this->plans[array_key_last($this->plans)] ?? $this->plans[0];

        Subscription::query()->create([
            'therapist_id' => $physio->id,
            'plan_id' => $plan->id,
            'duration' => 12,
            'total_price' => (float) $plan->price * 12,
            'status' => SubscriptionStatus::Active,
            'plan_json' => ['name' => $plan->name, 'price' => (float) $plan->price],
        ]);

        $profile = $physio->therapistProfile;
        $profile?->update([
            'subscription_ends_at' => Carbon::parse(FullDemoScale::DATE_END)->addMonths(6),
            'max_patients' => max((int) $profile->max_patients, (int) ($plan->max_patients ?? 150)),
            'max_storage' => max((int) $profile->max_storage, (int) ($plan->max_storage_mb ?? 3072)),
        ]);
    }

    /**
     * @return list<User> index 0 is always physio@example.com
     */
    private function seedTherapists(): array
    {
        $physio = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->with('therapistProfile')
            ->firstOrFail();

        $therapists = [$physio];
        $needed = max(0, $this->scale->therapistCount - 1);

        $firstNames = ['Ahmad', 'Layla', 'Omar', 'Nour', 'Karim', 'Rana', 'Fadi', 'Maya', 'Walid', 'Sara', 'Nabil', 'Dina', 'Georges', 'Rita', 'Tony'];
        $lastNames = ['Khoury', 'Haddad', 'Nasr', 'Saad', 'Frem', 'Gemayel', 'Aoun', 'Berri', 'Haroun', 'Nassar', 'Mansour', 'Rizk'];

        for ($i = 1; $i <= $needed; $i++) {
            $email = FullDemoScale::MARKER_PREFIX.'therapist-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT).'@example.com';

            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'first_name' => $firstNames[($i - 1) % count($firstNames)],
                    'middle_name' => null,
                    'last_name' => $lastNames[($i - 1) % count($lastNames)],
                    'phone' => '+9617'.str_pad((string) (6000000 + $i), 7, '0', STR_PAD_LEFT),
                    'date_of_birth' => Carbon::parse('1980-01-01')->addDays($i * 37)->toDateString(),
                    'gender' => $i % 2 === 0 ? 'female' : 'male',
                    'password' => 'password',
                    'is_active' => $i % 17 !== 0,
                    'created_at' => Carbon::parse(FullDemoScale::DATE_START)->addDays(min($i, 180)),
                    'updated_at' => now(),
                ],
            );
            User::query()->whereKey($user->id)->update(['role' => UserRole::Therapist->value]);

            TherapistProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'type' => TherapistType::PhysicalTherapist,
                    'license_nb' => 'FULL-DEMO-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'clinic_address' => 'Full demo clinic #'.$i,
                    'max_patients' => 200,
                    'max_storage' => 5120,
                    'storage_used_bytes' => 0,
                ],
            );

            $therapists[] = $user->fresh(['therapistProfile']);
            $this->therapistsCreated++;
        }

        return $therapists;
    }

    /**
     * @param  list<User>  $therapists
     */
    private function seedSubscriptionsAndPayments(array $therapists): void
    {
        $statuses = [
            SubscriptionStatus::Active,
            SubscriptionStatus::Active,
            SubscriptionStatus::Active,
            SubscriptionStatus::Cancelled,
            SubscriptionStatus::Expired,
        ];

        $paidNeeded = 5;
        $paidCreated = (int) Payment::query()->where('status', PaymentStatus::Paid)->count();

        foreach ($therapists as $index => $therapist) {
            if ($index === 0) {
                continue;
            }

            if (Subscription::query()->where('therapist_id', $therapist->id)->exists()) {
                continue;
            }

            $plan = $this->plans[$index % count($this->plans)];
            $status = $statuses[$index % count($statuses)];
            $duration = [1, 3, 6, 12][$index % 4];
            $createdAt = Carbon::parse(FullDemoScale::DATE_START)->addDays(($index * 5) % 150);

            $subscription = Subscription::query()->create([
                'therapist_id' => $therapist->id,
                'plan_id' => $plan->id,
                'duration' => $duration,
                'total_price' => round((float) $plan->price * $duration, 2),
                'status' => $status,
                'cancelled_at' => $status === SubscriptionStatus::Cancelled
                    ? $createdAt->copy()->addMonths(1)
                    : null,
                'plan_json' => ['name' => $plan->name, 'price' => (float) $plan->price],
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $endsAt = match ($status) {
                SubscriptionStatus::Active => Carbon::parse(FullDemoScale::DATE_END)->addMonths(2),
                SubscriptionStatus::Cancelled => $createdAt->copy()->addDays(20),
                SubscriptionStatus::Expired => Carbon::parse('2026-03-01'),
            };

            $therapist->therapistProfile?->update([
                'subscription_ends_at' => $endsAt,
                'max_patients' => (int) ($plan->max_patients ?? 150),
                'max_storage' => (int) ($plan->max_storage_mb ?? 3072),
            ]);

            $shouldPay = $status === SubscriptionStatus::Active
                && ($paidCreated < $paidNeeded || $index <= 6);

            if ($shouldPay) {
                Payment::query()->create([
                    'subscription_id' => $subscription->id,
                    'amount' => (float) $subscription->total_price,
                    'currency' => 'USD',
                    'payment_provider' => 'demo',
                    'transaction_id' => 'full-demo-pay-'.Str::uuid()->toString(),
                    'status' => PaymentStatus::Paid,
                    'paid_at' => $createdAt->copy()->addDay(),
                    'invoice_number' => 'INV-FULL-'.str_pad((string) $subscription->id, 6, '0', STR_PAD_LEFT),
                    'notes' => 'Full demo paid payment',
                    'provider_response' => ['mode' => 'demo', 'source' => 'FullDemoDatasetSeeder'],
                ]);
                $this->paymentsCreated++;
                $paidCreated++;
            }
        }

        // Guarantee physio has at least one paid payment toward the analytics GATE.
        $physio = $therapists[0];
        $physioSub = Subscription::query()
            ->where('therapist_id', $physio->id)
            ->latest('id')
            ->first();

        if ($physioSub !== null && ! Payment::query()->where('subscription_id', $physioSub->id)->where('status', PaymentStatus::Paid)->exists()) {
            Payment::query()->create([
                'subscription_id' => $physioSub->id,
                'amount' => (float) $physioSub->total_price,
                'currency' => 'USD',
                'payment_provider' => 'demo',
                'transaction_id' => 'full-demo-pay-physio-'.Str::uuid()->toString(),
                'status' => PaymentStatus::Paid,
                'paid_at' => Carbon::parse('2026-02-01'),
                'invoice_number' => 'INV-FULL-PHYSIO',
                'notes' => 'Full demo physio payment',
                'provider_response' => ['mode' => 'demo', 'source' => 'FullDemoDatasetSeeder'],
            ]);
            $this->paymentsCreated++;
        }
    }

    /**
     * @return list<int> patients per therapist index
     */
    private function distributePatients(int $therapistCount): array
    {
        $buckets = array_fill(0, $therapistCount, 0);
        $physioTarget = min($this->scale->physioPatientTarget, $this->scale->patientCount);
        $buckets[0] = $physioTarget;

        $remaining = $this->scale->patientCount - $physioTarget;
        $otherCount = max(1, $therapistCount - 1);

        if ($remaining <= 0 || $therapistCount <= 1) {
            return $buckets;
        }

        $weights = [];
        for ($i = 1; $i < $therapistCount; $i++) {
            $weights[$i] = 1 / sqrt($i);
        }
        $weightSum = array_sum($weights);

        $assigned = 0;
        for ($i = 1; $i < $therapistCount; $i++) {
            $share = (int) floor($remaining * ($weights[$i] / $weightSum));
            $buckets[$i] = max(1, $share);
            $assigned += $buckets[$i];
        }

        $delta = $remaining - $assigned;
        $cursor = 1;
        while ($delta !== 0 && $otherCount > 0) {
            if ($delta > 0) {
                $buckets[$cursor]++;
                $delta--;
            } else {
                if ($buckets[$cursor] > 1) {
                    $buckets[$cursor]--;
                    $delta++;
                }
            }
            $cursor = $cursor >= $therapistCount - 1 ? 1 : $cursor + 1;
        }

        // Cap non-physio buckets below physio; redistribute overflow to therapists with room.
        $cap = max(1, $physioTarget - 1);
        $overflow = 0;
        for ($i = 1; $i < $therapistCount; $i++) {
            if ($buckets[$i] > $cap) {
                $overflow += $buckets[$i] - $cap;
                $buckets[$i] = $cap;
            }
        }

        $cursor = 1;
        while ($overflow > 0 && $otherCount > 0) {
            if ($buckets[$cursor] < $cap) {
                $buckets[$cursor]++;
                $overflow--;
            }
            $next = $cursor + 1;
            $cursor = $next >= $therapistCount ? 1 : $next;

            // Safety: if everyone is capped, stop (physio already has the richest seat).
            if ($cursor === 1 && $this->allBucketsAtCap($buckets, $cap)) {
                break;
            }
        }

        return $buckets;
    }

    /**
     * @param  list<int>  $buckets
     */
    private function allBucketsAtCap(array $buckets, int $cap): bool
    {
        for ($i = 1, $n = count($buckets); $i < $n; $i++) {
            if ($buckets[$i] < $cap) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<User>  $therapists
     * @return array<int, list<int>> therapistUserId => exercise ids
     */
    private function seedExercisesForTherapists(array $therapists): array
    {
        $map = [];
        $shared = Exercise::query()
            ->where('is_default', true)
            ->orWhere('user_id', $therapists[0]->id)
            ->limit(8)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        foreach ($therapists as $index => $therapist) {
            $ids = $shared;

            if ($index === 0 || $index <= 5) {
                $created = Exercise::query()->create([
                    'user_id' => $therapist->id,
                    'name' => 'Full Demo Mobility '.$index,
                    'desc' => 'Seeded exercise for full demo dataset.',
                    'instructions' => 'Perform controlled reps with focus on form.',
                    'target_munscle' => 'gluteus_maximus',
                    'body_area' => 'hip',
                    'difficulety_klevel' => 'beginner',
                    'equipment_needed' => 'Resistance band',
                    'is_active' => true,
                    'is_default' => false,
                ]);
                $ids[] = (int) $created->id;
            }

            $map[(int) $therapist->id] = array_values(array_unique($ids));
        }

        return $map;
    }

    /**
     * @param  list<int>  $exerciseIds
     */
    private function seedPatientsForTherapist(
        User $therapist,
        int $target,
        array $exerciseIds,
        bool $isPhysio,
    ): void {
        if ($isPhysio) {
            $existing = Patient::query()->where('therapist_id', $therapist->id)->count();
            $target = max(0, $target - $existing);
        }

        if ($target <= 0) {
            return;
        }

        $maleNames = ['Ahmad', 'Hassan', 'Omar', 'Karim', 'Rami', 'Fadi', 'Nabil', 'Walid', 'Georges', 'Elias'];
        $femaleNames = ['Layla', 'Nour', 'Rana', 'Maya', 'Sara', 'Hala', 'Dina', 'Yara', 'Nadine', 'Rita'];
        $lastNames = ['Khoury', 'Haddad', 'Nasr', 'Saad', 'Frem', 'Gemayel', 'Aoun', 'Berri', 'Haroun', 'Nassar'];
        $bodyAreas = ['Lower Back', 'Knee', 'Shoulder', 'Neck', 'Hip', 'Ankle', 'Wrist', 'Elbow'];
        $severities = ['mild', 'moderate', 'severe'];
        $caseStatuses = ['active', 'on_hold', 'closed'];
        $diagnoses = [
            'Lumbar disc herniation', 'Rotator cuff tear', 'ACL sprain',
            'Cervical spondylosis', 'Plantar fasciitis', 'Tennis elbow',
            'Frozen shoulder', 'Sciatica', 'Meniscus tear',
        ];
        $medications = ['Ibuprofen', 'Diclofenac', 'Paracetamol', 'Naproxen', 'Voltaren'];
        $professions = ['Teacher', 'Engineer', 'Nurse', 'Driver', 'Accountant', 'Student', 'Retired'];

        $rangeStart = Carbon::parse(FullDemoScale::DATE_START)->startOfDay();
        $rangeEnd = Carbon::parse(FullDemoScale::DATE_END)->endOfDay();
        $rangeSeconds = max(1, $rangeStart->diffInSeconds($rangeEnd));

        $chunks = array_chunk(range(0, $target - 1), 75);

        foreach ($chunks as $chunk) {
            $this->patientFileNoRepository->acquireFileNoGenerationLock();

            $appointmentRows = [];
            $sessionExerciseRows = [];

            Model::withoutEvents(function () use (
                $chunk,
                $target,
                $therapist,
                $isPhysio,
                $maleNames,
                $femaleNames,
                $lastNames,
                $bodyAreas,
                $severities,
                $caseStatuses,
                $diagnoses,
                $medications,
                $professions,
                $exerciseIds,
                $rangeStart,
                $rangeSeconds,
                &$appointmentRows,
                &$sessionExerciseRows,
            ): void {
                foreach ($chunk as $i) {
                    $gender = fake()->randomElement(['male', 'female']);
                    $firstName = fake()->randomElement($gender === 'male' ? $maleNames : $femaleNames);
                    $lastName = fake()->randomElement($lastNames);
                    $offset = $target > 1 ? $i / ($target - 1) : 0.0;
                    $createdAt = $rangeStart->copy()->addSeconds((int) round($offset * $rangeSeconds));

                    $email = sprintf(
                        '%spatient-%d-%d@example.com',
                        FullDemoScale::MARKER_PREFIX,
                        (int) $therapist->id,
                        $i + 1,
                    );

                    $userId = (int) DB::table('users')->insertGetId([
                        'first_name' => $firstName,
                        'middle_name' => null,
                        'last_name' => $lastName,
                        'email' => $email,
                        'phone' => '+9618'.str_pad((string) (++$this->phoneSeq), 7, '0', STR_PAD_LEFT),
                        'date_of_birth' => fake()->dateTimeBetween('-70 years', '-12 years')->format('Y-m-d'),
                        'gender' => $gender,
                        'password' => $this->passwordHash,
                        'role' => UserRole::Patient->value,
                        'is_active' => true,
                        'nationality' => fake()->randomElement(['Lebanese', 'Syrian', 'Palestinian', 'Egyptian']),
                        'account_claimed_at' => $isPhysio && $i < 3 ? $createdAt : null,
                        'portal_enabled_at' => $isPhysio && $i < 3 ? $createdAt : null,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);

                    $fileNo = $this->patientFileNoRepository->generateFileNo();

                    $patientId = (int) DB::table('patients')->insertGetId([
                        'user_id' => $userId,
                        'therapist_id' => $therapist->id,
                        'file_no' => $fileNo,
                        'profession' => fake()->randomElement($professions),
                        'reffered_by' => fake()->optional(0.45)->name(),
                        'referred_date' => fake()->optional(0.45)->dateTimeBetween(FullDemoScale::DATE_START, $createdAt)?->format('Y-m-d'),
                        'first_visit_date' => $createdAt->toDateString(),
                        'is_active' => true,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);

                    $this->patientsCreated++;

                    // The account booking code, as activation makes it (every demo patient has a password).
                    // Skipped on a machine without BOOKING_CODE_HASH_KEY: the demo data still loads.
                    if (filled(config('booking.code_hash_key'))) {
                        $account = User::query()->find($userId);

                        if ($account !== null) {
                            app(AccountBookingCodeService::class)->assignIfMissing($account);
                        }
                    }

                    if (fake()->boolean(35)) {
                        MedicationHistory::query()->create([
                            'user_id' => $userId,
                            'medicationm_name' => fake()->randomElement($medications),
                            'dosage' => fake()->randomElement(['500mg', '200mg', '400mg']),
                            'frequency' => fake()->randomElement(['Once daily', 'Twice daily', 'As needed']),
                            'start_date' => $createdAt->copy()->subWeeks(2)->toDateString(),
                            'end_date' => null,
                        ]);
                    }

                    if (fake()->boolean(25)) {
                        MedicalHistory::query()->create([
                            'user_id' => $userId,
                            'chronic_disease' => fake()->optional(0.6)->randomElement(['Hypertension', 'Diabetes Type 2', 'Asthma']),
                            'allergies' => fake()->optional(0.4)->randomElement(['Penicillin', 'NSAID sensitivity', 'Latex']),
                            'since' => $createdAt->copy()->subYears(2)->toDateString(),
                            'notes' => 'Seeded clinical history.',
                        ]);
                    }

                    if (fake()->boolean(15)) {
                        SurgicalHistory::query()->create([
                            'user_id' => $userId,
                            'surgery_name' => fake()->randomElement(['Appendectomy', 'ACL reconstruction', 'Meniscectomy']),
                            'surgery_date' => $createdAt->copy()->subYears(fake()->numberBetween(1, 10))->toDateString(),
                            'hospital' => 'Demo General Hospital',
                            'surgeon' => 'Dr. '.fake()->lastName(),
                            'notes' => null,
                        ]);
                    }

                    if (fake()->boolean(12)) {
                        PreviousRehabilation::query()->create([
                            'user_id' => $userId,
                            'condition' => fake()->randomElement($diagnoses),
                            'treatment_type' => 'Physiotherapy',
                            'duration' => fake()->randomElement(['4 weeks', '6 weeks', '3 months']),
                            'clinic' => 'City Rehab Center',
                            'notes' => null,
                        ]);
                    }

                    $injuryIds = [];
                    $caseCount = fake()->numberBetween(1, $isPhysio ? 3 : 2);

                    for ($c = 0; $c < $caseCount; $c++) {
                        $caseStart = fake()->dateTimeBetween(FullDemoScale::DATE_START, min($createdAt, Carbon::parse(FullDemoScale::DATE_END)));
                        $status = fake()->randomElement($caseStatuses);
                        $caseEnd = $status === 'closed'
                            ? fake()->dateTimeBetween($caseStart, FullDemoScale::DATE_END)
                            : null;

                        $injury = Injury::query()->create([
                            'user_id' => $userId,
                            'therapist_id' => $therapist->id,
                            'title' => fake()->randomElement($bodyAreas).' Rehabilitation',
                            'body_area' => fake()->randomElement($bodyAreas),
                            'severity' => fake()->randomElement($severities),
                            'status' => $status,
                            'injury_date' => Carbon::instance($caseStart)->toDateString(),
                            'end_date' => $caseEnd ? Carbon::instance($caseEnd)->toDateString() : null,
                            'diagnose' => fake()->randomElement($diagnoses),
                            'cause' => fake()->optional(0.7)->sentence(6),
                            'notes' => fake()->optional(0.4)->sentence(8),
                            'created_at' => $caseStart,
                            'updated_at' => $caseStart,
                        ]);
                        $injuryIds[] = (int) $injury->id;
                        $this->casesCreated++;

                        $sessionCount = fake()->numberBetween(1, $isPhysio ? 8 : 4);
                        $sessionDate = Carbon::instance($caseStart);

                        for ($s = 0; $s < $sessionCount; $s++) {
                            $sessionDate = $sessionDate->copy()->addDays(fake()->numberBetween(3, 10));
                            if ($sessionDate->gt(Carbon::parse(FullDemoScale::DATE_END))) {
                                break;
                            }

                            $session = WorkoutSession::query()->create([
                                'injury_id' => $injury->id,
                                'therapist_id' => $therapist->id,
                                'session_date' => $sessionDate->toDateString(),
                                'duration_minutes' => fake()->randomElement([30, 45, 60]),
                                'pain_level_before' => fake()->numberBetween(2, 9),
                                'pain_level_after' => fake()->numberBetween(0, 6),
                                'notes' => fake()->optional(0.5)->sentence(6),
                            ]);
                            $this->sessionsCreated++;

                            if ($exerciseIds !== []) {
                                $picked = fake()->randomElements(
                                    $exerciseIds,
                                    min(fake()->numberBetween(1, 2), count($exerciseIds)),
                                );
                                foreach ($picked as $exerciseId) {
                                    $sessionExerciseRows[] = [
                                        'session_id' => $session->id,
                                        'exercise_id' => $exerciseId,
                                        'sets' => fake()->numberBetween(2, 4),
                                        'reps' => fake()->numberBetween(8, 15),
                                        'duration_seconds' => fake()->optional(0.3)->numberBetween(30, 90),
                                        'eequipment' => fake()->optional(0.3)->randomElement(['Resistance band', 'Foam roller', 'None']),
                                        'notes' => null,
                                        'created_at' => $sessionDate,
                                        'updated_at' => $sessionDate,
                                    ];
                                }
                            }
                        }
                    }

                    $appointmentRows = array_merge(
                        $appointmentRows,
                        $this->buildWeekAppointments(
                            therapistUserId: (int) $therapist->id,
                            patientId: $patientId,
                            injuryIds: $injuryIds,
                            from: $createdAt,
                        ),
                    );
                }
            });

            foreach (array_chunk($appointmentRows, 200) as $batch) {
                DB::table('appointment_schedules')->insert($batch);
                $this->appointmentsCreated += count($batch);
            }

            foreach (array_chunk($sessionExerciseRows, 200) as $batch) {
                DB::table('session_exercise')->insert($batch);
            }
        }
    }

    /**
     * @param  list<int>  $injuryIds
     * @return list<array<string, mixed>>
     */
    private function buildWeekAppointments(
        int $therapistUserId,
        int $patientId,
        array $injuryIds,
        Carbon $from,
    ): array {
        $rows = [];
        $end = Carbon::parse(FullDemoScale::DATE_END);
        $week = $from->copy()->startOfWeek(Carbon::MONDAY);
        $statuses = [
            AppointmentStatus::Completed->value,
            AppointmentStatus::Completed->value,
            AppointmentStatus::Scheduled->value,
            AppointmentStatus::Cancelled->value,
            AppointmentStatus::Missed->value,
        ];
        $types = [
            AppointmentType::Initial->value,
            AppointmentType::FollowUp->value,
            AppointmentType::FollowUp->value,
            AppointmentType::ReAssessment->value,
            AppointmentType::Discharge->value,
        ];
        $hours = [9, 10, 11, 14, 15, 16];

        $apptCount = fake()->numberBetween(2, 6);
        $made = 0;

        while ($week->lte($end) && $made < $apptCount) {
            $day = $week->copy()->addDays(fake()->numberBetween(0, 4));
            if ($day->lt($from) || $day->gt($end)) {
                $week->addWeek();

                continue;
            }

            $hour = fake()->randomElement($hours);
            $minute = fake()->randomElement([0, 15, 30, 45]);
            $status = fake()->randomElement($statuses);
            if ($day->isFuture() && $status === AppointmentStatus::Completed->value) {
                $status = AppointmentStatus::Scheduled->value;
            }

            $rows[] = [
                'therapist_id' => $therapistUserId,
                'patient_id' => $patientId,
                'guest_patient_name' => null,
                'injury_id' => $injuryIds !== [] && fake()->boolean(55)
                    ? fake()->randomElement($injuryIds)
                    : null,
                'date' => $day->toDateString(),
                'time' => sprintf('%02d:%02d:00', $hour, $minute),
                'duration' => fake()->randomElement([30, 45, 60]),
                'type' => $made === 0 ? AppointmentType::Initial->value : fake()->randomElement($types),
                'status' => $status,
                'notes' => fake()->optional(0.25)->sentence(4),
                'workout_session_id' => null,
                'created_at' => $day,
                'updated_at' => $day,
            ];
            $made++;
            $week->addWeek();
        }

        return $rows;
    }

    /**
     * @param  list<User>  $therapists
     */
    private function seedGuestAppointments(array $therapists): void
    {
        $rows = [];
        $sample = array_slice($therapists, 0, min(8, count($therapists)));

        foreach ($sample as $index => $therapist) {
            for ($g = 0; $g < 2; $g++) {
                $day = Carbon::parse(FullDemoScale::DATE_START)->addWeeks($index + $g)->addDays(2);
                if ($day->gt(Carbon::parse(FullDemoScale::DATE_END))) {
                    continue;
                }

                $rows[] = [
                    'therapist_id' => $therapist->id,
                    'patient_id' => null,
                    'guest_patient_name' => 'Walk-In '.fake()->firstName(),
                    'injury_id' => null,
                    'date' => $day->toDateString(),
                    'time' => '11:30:00',
                    'duration' => 30,
                    'type' => AppointmentType::Initial->value,
                    'status' => AppointmentStatus::Completed->value,
                    'notes' => 'Guest / walk-in appointment',
                    'workout_session_id' => null,
                    'created_at' => $day,
                    'updated_at' => $day,
                ];
            }
        }

        if ($rows !== []) {
            DB::table('appointment_schedules')->insert($rows);
            $this->appointmentsCreated += count($rows);
        }
    }

    /**
     * @param  list<User>  $therapists
     */
    private function seedFinanceTransactions(array $therapists): void
    {
        $sample = array_values(array_filter(
            array_slice($therapists, 0, min(6, count($therapists))),
            static fn (User $u): bool => true,
        ));

        $incomeNames = ['Session Fees', 'Consultation', 'Other Income'];
        $expenseNames = ['Rent', 'Utilities', 'Supplies', 'Equipment', 'Other Expense'];

        foreach ($sample as $therapistIndex => $therapist) {
            if (Transaction::query()->where('therapist_id', $therapist->id)->where('description', 'like', 'Full demo%')->exists()) {
                continue;
            }

            for ($month = 1; $month <= 8; $month++) {
                $base = Carbon::create(2026, $month, 1);
                $monthCap = $month === 8
                    ? Carbon::parse(FullDemoScale::DATE_END)
                    : $base->copy()->endOfMonth();

                foreach ($incomeNames as $offset => $name) {
                    if (! isset($this->categories[$name])) {
                        continue;
                    }
                    $date = $base->copy()->addDays(3 + $offset * 4);
                    if ($date->gt($monthCap)) {
                        $date = $monthCap->copy();
                    }
                    Transaction::query()->create([
                        'therapist_id' => $therapist->id,
                        'transaction_category_id' => $this->categories[$name]->id,
                        'type' => TransactionType::Income->value,
                        'description' => 'Full demo '.$name.' M'.$month,
                        'amount' => number_format(80 + ($therapistIndex * 15) + ($month * 10) + ($offset * 5), 2, '.', ''),
                        'transaction_date' => $date->toDateString(),
                    ]);
                    $this->transactionsCreated++;
                }

                foreach (array_slice($expenseNames, 0, 3) as $offset => $name) {
                    if (! isset($this->categories[$name])) {
                        continue;
                    }
                    $date = $base->copy()->addDays(5 + $offset * 5);
                    if ($date->gt($monthCap)) {
                        $date = $monthCap->copy();
                    }
                    Transaction::query()->create([
                        'therapist_id' => $therapist->id,
                        'transaction_category_id' => $this->categories[$name]->id,
                        'type' => TransactionType::Expense->value,
                        'description' => 'Full demo '.$name.' M'.$month,
                        'amount' => number_format(40 + ($month * 8) + ($offset * 12), 2, '.', ''),
                        'transaction_date' => $date->toDateString(),
                    ]);
                    $this->transactionsCreated++;
                }
            }
        }
    }

    /**
     * @param  list<User>  $therapists
     */
    private function seedInAppNotifications(array $therapists, User $physio): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->first();
        $patient1 = User::query()->where('email', PatientSeeder::DEMO_PATIENT_EMAIL)->first();

        $entries = [];

        if ($admin !== null) {
            $entries[] = $this->notificationRow(
                from: $physio->id,
                to: $admin->id,
                type: ClinicalNotificationType::PATIENT_CREATED->value,
                title: 'New patient registered',
                body: 'A new patient was added by Physio Demo.',
                at: Carbon::parse('2026-06-01'),
            );
            $entries[] = $this->notificationRow(
                from: $physio->id,
                to: $admin->id,
                type: SystemNotificationType::STORAGE_80->value,
                title: 'Storage warning',
                body: 'A therapist crossed 80% storage usage.',
                at: Carbon::parse('2026-06-15'),
            );
        }

        $systemFrom = $admin?->id ?? $physio->id;

        $entries[] = $this->notificationRow(
            from: $systemFrom,
            to: $physio->id,
            type: SystemNotificationType::SUB_EXPIRY_7D->value,
            title: 'Subscription expiring',
            body: 'Your subscription expires in 7 days.',
            at: Carbon::parse('2026-07-01'),
        );
        $entries[] = $this->notificationRow(
            from: $systemFrom,
            to: $physio->id,
            type: ClinicalNotificationType::CASE_OPENED->value,
            title: 'Case opened',
            body: 'A new rehabilitation case was opened.',
            at: Carbon::parse('2026-05-10'),
        );
        $entries[] = $this->notificationRow(
            from: $systemFrom,
            to: $physio->id,
            type: PhysioNotificationType::ASSESSMENT_DUE->value,
            title: 'Assessment due',
            body: 'Reassessment is due for an active case.',
            at: Carbon::parse('2026-07-10'),
            status: 'unread',
        );

        if ($patient1 !== null) {
            $entries[] = $this->notificationRow(
                from: $physio->id,
                to: $patient1->id,
                type: PhysioNotificationType::EXERCISE_PLAN_ASSIGNED->value,
                title: 'Exercise plan assigned',
                body: 'Your therapist assigned a new home exercise plan.',
                at: Carbon::parse('2026-06-20'),
            );
            $entries[] = $this->notificationRow(
                from: $physio->id,
                to: $patient1->id,
                type: PhysioNotificationType::SESSION_COMPLETED->value,
                title: 'Session completed',
                body: 'Your latest session has been recorded.',
                at: Carbon::parse('2026-07-05'),
                status: 'read',
                readAt: Carbon::parse('2026-07-06'),
            );
            $entries[] = $this->notificationRow(
                from: $physio->id,
                to: $patient1->id,
                type: ClinicalNotificationType::CASE_CLOSED->value,
                title: 'Case closed',
                body: 'One of your cases was marked closed.',
                at: Carbon::parse('2026-04-01'),
                status: 'read',
                readAt: Carbon::parse('2026-04-02'),
            );
        }

        foreach (array_slice($therapists, 1, 5) as $therapist) {
            $entries[] = $this->notificationRow(
                from: $systemFrom,
                to: $therapist->id,
                type: SystemNotificationType::ACCOUNT_REACTIVATED->value,
                title: 'Account ready',
                body: 'Your TheraLink therapist account is ready.',
                at: Carbon::parse('2026-03-01')->addDays((int) $therapist->id % 20),
            );
        }

        $marker = 'full-demo-notification';
        Notification::query()->where('title', 'like', 'Full demo%')->delete();

        foreach ($entries as $entry) {
            $entry['title'] = str_starts_with($entry['title'], 'Full demo')
                ? $entry['title']
                : 'Full demo — '.$entry['title'];
            $entry['metadata'] = json_encode(['source' => $marker], JSON_THROW_ON_ERROR);
            DB::table('notifications')->insert($entry);
            $this->notificationsCreated++;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationRow(
        int $from,
        int $to,
        string $type,
        string $title,
        string $body,
        Carbon $at,
        string $status = 'unread',
        ?Carbon $readAt = null,
    ): array {
        return [
            'from_user_id' => $from,
            'to_user_id' => $to,
            'user_id' => $to,
            'type' => $type,
            'title' => $title,
            'message' => $body,
            'body' => $body,
            'status' => $status,
            'read_at' => $readAt,
            'severity' => null,
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }

    /**
     * @param  list<User>  $therapists
     */
    private function seedFileUsage(array $therapists): void
    {
        $sample = array_slice($therapists, 0, min(8, count($therapists)));

        foreach ($sample as $index => $therapist) {
            if (FileUsage::query()->where('user_id', $therapist->id)->where('file_path', 'like', 'full-demo/%')->exists()) {
                continue;
            }

            $totalBytes = 0;
            $fileCount = $index === 0 ? 12 : fake()->numberBetween(3, 8);

            for ($f = 0; $f < $fileCount; $f++) {
                $size = fake()->numberBetween(200_000, 4_000_000);
                $totalBytes += $size;
                $name = fake()->randomElement(['mri-report.pdf', 'xray.jpg', 'referral.pdf', 'assessment.pdf']);

                FileUsage::query()->create([
                    'user_id' => $therapist->id,
                    'uploaded_by' => $therapist->id,
                    'source_type' => fake()->randomElement(['patient_document', 'injury_document', 'session_document']),
                    'source_id' => $f + 1,
                    'file_name' => $name,
                    'file_size' => $size,
                    'file_path' => 'full-demo/'.$therapist->id.'/'.$f.'-'.$name,
                    'created_at' => Carbon::parse(FullDemoScale::DATE_START)->addDays(($index * 7) + $f),
                    'updated_at' => Carbon::parse(FullDemoScale::DATE_START)->addDays(($index * 7) + $f),
                ]);
                $this->fileUsageCreated++;
            }

            $therapist->therapistProfile?->update([
                'storage_used_bytes' => $totalBytes,
            ]);
        }
    }

    private function wipeMarkerData(): void
    {
        $this->command?->warn('FULL_DEMO_FORCE: wiping previous full-demo-* marker data…');

        $userIds = User::query()
            ->where('email', 'like', FullDemoScale::MARKER_PREFIX.'%')
            ->pluck('id');

        if ($userIds->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($userIds): void {
            $patientIds = Patient::withTrashed()
                ->whereIn('user_id', $userIds)
                ->orWhereIn('therapist_id', $userIds)
                ->pluck('id');

            $patientUserIds = Patient::withTrashed()
                ->whereIn('id', $patientIds)
                ->pluck('user_id');

            $allUserIds = $userIds->merge($patientUserIds)->unique()->values();

            $injuryIds = DB::table('injuries')->whereIn('user_id', $allUserIds)->pluck('id');
            $sessionIds = DB::table('workout_sessions')->whereIn('injury_id', $injuryIds)->pluck('id');

            if ($sessionIds->isNotEmpty()) {
                DB::table('session_exercise')->whereIn('session_id', $sessionIds)->delete();
            }
            if ($injuryIds->isNotEmpty()) {
                DB::table('workout_sessions')->whereIn('injury_id', $injuryIds)->delete();
                DB::table('injuries')->whereIn('id', $injuryIds)->delete();
            }

            DB::table('appointment_schedules')->whereIn('therapist_id', $userIds)->delete();
            DB::table('medication_history')->whereIn('user_id', $allUserIds)->delete();
            DB::table('medical_history')->whereIn('user_id', $allUserIds)->delete();
            DB::table('surgical_history')->whereIn('user_id', $allUserIds)->delete();
            DB::table('previous_rehabilation')->whereIn('user_id', $allUserIds)->delete();
            DB::table('file_usage')->whereIn('user_id', $userIds)->delete();
            DB::table('notifications')->whereIn('to_user_id', $allUserIds)->delete();
            DB::table('notifications')->where('title', 'like', 'Full demo%')->delete();
            DB::table('transactions')->whereIn('therapist_id', $userIds)->where('description', 'like', 'Full demo%')->delete();
            DB::table('transactions')->whereIn('therapist_id', $userIds)->delete();

            $subscriptionIds = Subscription::query()->whereIn('therapist_id', $userIds)->pluck('id');
            Payment::query()->whereIn('subscription_id', $subscriptionIds)->delete();
            Subscription::query()->whereIn('therapist_id', $userIds)->delete();

            Patient::withTrashed()->whereIn('id', $patientIds)->forceDelete();
            TherapistProfile::query()->whereIn('user_id', $userIds)->delete();
            Exercise::query()->whereIn('user_id', $userIds)->where('is_default', false)->delete();
            User::query()->whereIn('id', $allUserIds)->where('email', 'like', FullDemoScale::MARKER_PREFIX.'%')->forceDelete();
        });
    }

    private function markerTherapistCount(): int
    {
        return User::query()
            ->where('email', 'like', FullDemoScale::MARKER_PREFIX.'therapist-%')
            ->count();
    }

    /**
     * @return array<string, TransactionCategory>
     */
    private function resolveCategories(): array
    {
        $names = [
            'Session Fees', 'Consultation', 'Other Income',
            'Rent', 'Utilities', 'Equipment', 'Supplies', 'Other Expense',
        ];

        $resolved = [];
        foreach ($names as $name) {
            $type = in_array($name, ['Session Fees', 'Consultation', 'Other Income'], true)
                ? TransactionType::Income->value
                : TransactionType::Expense->value;

            $category = TransactionCategory::query()
                ->whereNull('therapist_id')
                ->where('type', $type)
                ->where('name', $name)
                ->first();

            if ($category !== null) {
                $resolved[$name] = $category;
            }
        }

        return $resolved;
    }

    private function forgetCaches(): void
    {
        app(AdminAnalyticsSectionCache::class)->bumpVersion();
        AdminDashboardCache::forget();
        Cache::forget('admin:storage:stats');
    }

    private function printSummary(float $startedAt): void
    {
        $duration = round(microtime(true) - $startedAt, 1);

        $physioId = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->value('id');

        $this->command?->newLine();
        $this->command?->info('FullDemoDatasetSeeder complete.');
        $this->command?->table(
            ['Metric', 'Value'],
            [
                ['Scale', $this->scale->label],
                ['Marker therapists created', (string) $this->therapistsCreated],
                ['Patients created (this run)', (string) $this->patientsCreated],
                ['Cases', (string) $this->casesCreated],
                ['Sessions', (string) $this->sessionsCreated],
                ['Appointments', (string) $this->appointmentsCreated],
                ['Transactions', (string) $this->transactionsCreated],
                ['In-app notifications', (string) $this->notificationsCreated],
                ['Paid payments created', (string) $this->paymentsCreated],
                ['File usage rows', (string) $this->fileUsageCreated],
                ['Physio patient total', (string) Patient::query()->where('therapist_id', $physioId)->count()],
                ['Paid payments (DB total)', (string) Payment::query()->where('status', PaymentStatus::Paid)->count()],
                ['Duration', "{$duration}s"],
            ],
        );

        $this->command?->newLine();
        $this->command?->info('Credentials (password for all): password');
        $this->command?->line('  admin@example.com     → /admin-dashboard');
        $this->command?->line('  physio@example.com    → /physio-dashboard (richest therapist)');
        $this->command?->line('  patient1@example.com  → /patient-dashboard (claimed + portal enabled)');
        $this->command?->warn('Revenue charts: still "coming soon" (GATE may show sufficient payment history).');
    }
}
