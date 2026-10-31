<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local QA data for online booking (docs/najdi/specs/online-booking-local-qa.md).
 *
 * Never registered in DatabaseSeeder: run it by name, on a local database only.
 *
 *   php artisan db:seed --class=BookingDemoSeeder
 *
 * Creates one demo therapist with booking enabled, two offered locations (capacity 1 and 2), weekly
 * working hours that cover the next 14 days, one whole day block, one returning patient with a phone,
 * and two pending requests. It writes only rows it creates: it never updates or deletes an existing
 * row, and when the demo therapist or the demo link already exists it stops before writing anything.
 */
class BookingDemoSeeder extends Seeder
{
    public const THERAPIST_EMAIL = 'booking.demo@example.test';

    public const SLUG = 'DMXP-7K2R';

    public const PASSWORD = 'password';

    public const RETURNING_PATIENT_PHONE = '71 555 001';

    /** Typed with the phone on the public link to book as returning (spec 7.2 step 4). */
    public const RETURNING_PATIENT_FILE_NO = 'DEMO-LAYLA';

    public const NEW_PATIENT_PHONE = '71 555 002';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('BookingDemoSeeder never runs in production.');
        }

        foreach (['phone_hash_key' => 'BOOKING_PHONE_HASH_KEY', 'manage_token_key' => 'BOOKING_MANAGE_TOKEN_KEY'] as $config => $env) {
            if (trim((string) config("booking.{$config}")) === '') {
                throw new RuntimeException("{$env} is not set. Set it in .env first (see docs/najdi/specs/online-booking-local-qa.md).");
            }
        }

        if (User::query()->where('email', self::THERAPIST_EMAIL)->exists()
            || BookingSettings::query()->where('slug', self::SLUG)->exists()
            || Patient::query()->withTrashed()->where('file_no', self::RETURNING_PATIENT_FILE_NO)->exists()) {
            $this->command?->warn('The booking demo therapist or link already exists. Nothing was written.');

            return;
        }

        $phones = app(BookingPhoneService::class);
        $tokens = app(BookingTokenService::class);
        $links = [];

        DB::transaction(function () use ($phones, $tokens, &$links): void {
            $therapist = User::factory()->create([
                'first_name' => 'Booking',
                'middle_name' => null,
                'last_name' => 'Demo',
                'email' => self::THERAPIST_EMAIL,
                'phone' => '+96171000999',
                'email_verified_at' => now(),
                'password' => Hash::make(self::PASSWORD),
                'is_active' => true,
            ]);
            app(UserService::class)->assignRole($therapist, UserRole::Therapist);

            $profile = TherapistProfile::factory()->physicalTherapist()->create([
                'user_id' => $therapist->id,
                'timezone' => 'Asia/Beirut',
            ]);

            $this->assignPlan($profile, $therapist);

            BookingSettings::factory()->enabled()->create([
                'therapist_id' => $therapist->id,
                'slug' => self::SLUG,
            ]);

            $locations = [];

            foreach ([['Demo Clinic Hamra', 1], ['Demo Clinic Verdun', 2]] as $i => [$name, $capacity]) {
                $location = TherapistLocation::factory()->create([
                    'therapist_profile_id' => $profile->id,
                    'name' => $name,
                    'address' => $i === 0 ? 'Hamra Street, Beirut' : 'Verdun Street, Beirut',
                    'is_default' => $i === 0,
                ]);
                BookingLocationSettings::factory()->create([
                    'therapist_id' => $therapist->id,
                    'therapist_location_id' => $location->id,
                    'offered' => true,
                    'capacity' => $capacity,
                ]);

                // Every weekday 09:00 to 17:00, so any day of the next 14 has slots.
                foreach (range(0, 6) as $weekday) {
                    BookingWorkingHours::factory()->create([
                        'therapist_id' => $therapist->id,
                        'therapist_location_id' => $location->id,
                        'weekday' => $weekday,
                        'start_time' => '09:00:00',
                        'end_time' => '17:00:00',
                    ]);
                }

                $locations[] = $location;
            }

            // One whole day off for every location, a week ahead.
            $blockDate = CarbonImmutable::now('Asia/Beirut')->addDays(7)->toDateString();
            BookingBlock::factory()->dateRange($blockDate, $blockDate)->create([
                'therapist_id' => $therapist->id,
                'therapist_location_id' => null,
                'label' => 'Demo day off',
            ]);

            $returning = $phones->parse(self::RETURNING_PATIENT_PHONE);
            $patientUser = User::factory()->patient()->create([
                'first_name' => 'Layla',
                'middle_name' => null,
                'last_name' => 'Demo',
                'phone' => $returning->e164,
            ]);
            $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id, 'file_no' => self::RETURNING_PATIENT_FILE_NO]);

            // Two waiting requests: a new patient at the capacity 1 clinic, a returning patient at the capacity 2 clinic.
            $links['New patient request (Rami Demo, '.$locations[0]->name.')'] = $this->pendingRequest(
                $therapist, $locations[0], $tokens, $phones->parse(self::NEW_PATIENT_PHONE), BookingPatientType::New, null, null, 'Rami Demo', 2, '10:00', 60,
            );
            $links['Returning patient request (Layla Demo, '.$locations[1]->name.')'] = $this->pendingRequest(
                $therapist, $locations[1], $tokens, $returning, BookingPatientType::Returning, (int) $patient->id, (int) $patientUser->id, null, 3, '11:00', 45,
            );
        });

        $this->command?->info('Booking demo created.');
        $this->command?->line('  Therapist login: '.self::THERAPIST_EMAIL.' / '.self::PASSWORD);
        $this->command?->line('  Public link:     '.url('/book/'.self::SLUG));
        $this->command?->line('  Returning patient: phone '.self::RETURNING_PATIENT_PHONE.', file number '.self::RETURNING_PATIENT_FILE_NO);

        foreach ($links as $label => $url) {
            $this->command?->line("  {$label}: {$url}");
        }
    }

    private function assignPlan(TherapistProfile $profile, User $therapist): void
    {
        $plan = SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_PLAN_NAME)->first();

        if ($plan === null) {
            $this->command?->warn('Subscription plan "'.SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_PLAN_NAME.'" not found, so the demo therapist has no plan. Run SubscriptionPlanSeeder first if a page asks for one.');

            return;
        }

        app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $therapist->id,
            planId: (int) $plan->id,
            durationMonths: SubscriptionPlanSeeder::DEFAULT_DEMO_THERAPIST_DURATION_MONTHS,
        ));
    }

    /**
     * Written through Eloquent (the identity columns are encrypted casts). Returns the manage link.
     */
    private function pendingRequest(
        User $therapist,
        TherapistLocation $location,
        BookingTokenService $tokens,
        \App\Domains\Booking\Support\BookingPhone $phone,
        BookingPatientType $type,
        ?int $patientId,
        ?int $phoneOwnerId,
        ?string $fullName,
        int $daysAhead,
        string $time,
        int $duration,
    ): string {
        $uuid = (string) Str::uuid();
        $token = $tokens->forRequest($uuid);

        BookingRequest::query()->create([
            'uuid' => $uuid,
            'therapist_id' => $therapist->id,
            'therapist_location_id' => $location->id,
            'patient_id' => $patientId,
            'phone_owner_user_id' => $phoneOwnerId,
            'source' => BookingRequestSource::PublicLink->value,
            'patient_type' => $type->value,
            'confirmed_directly' => false,
            'date' => CarbonImmutable::now('Asia/Beirut')->addDays($daysAhead)->toDateString(),
            'start_time' => $time.':00',
            'duration_min' => $duration,
            'timezone_snapshot' => 'Asia/Beirut',
            'status' => BookingRequestStatus::Pending->value,
            'phone_e164' => $phone->e164,
            'phone_hash' => $phone->hash,
            'locale' => 'en',
            'full_name' => $fullName,
            'manage_token_hash' => $tokens->hash($token),
            'idempotency_key' => hash('sha256', $uuid),
            'expires_at' => now()->addHours(24),
        ]);

        return url('/booking/'.$token);
    }
}
