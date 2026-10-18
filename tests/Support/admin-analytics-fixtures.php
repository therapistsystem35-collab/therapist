<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonInterface;

if (! function_exists('aaPlan')) {
    function aaPlan(bool $trial = false, string $name = 'Plan'): SubscriptionPlan
    {
        return SubscriptionPlan::factory()->create(['is_free_trial' => $trial, 'name' => $name.' '.uniqid()]);
    }
}

if (! function_exists('aaTherapist')) {
    /**
     * Builds a therapist with a profile and one subscription.
     *
     * Options: plan (SubscriptionPlan|null for a manual-days subscription), ends (CarbonInterface),
     * payment ('real'|'demo'|null), user (user attributes), grace (bool), status, subscribed (false = no subscription).
     *
     * @param  array<string, mixed>  $options
     * @return array{0: User, 1: TherapistProfile, 2: Subscription|null}
     */
    function aaTherapist(array $options = []): array
    {
        $user = User::factory()->therapist()->create($options['user'] ?? []);
        $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create(array_filter([
            'subscription_ends_at' => $options['ends'] ?? now()->addMonths(2),
            'created_at' => $options['created_at'] ?? null,
        ]));

        if (($options['subscribed'] ?? true) === false) {
            return [$user, $profile, null];
        }

        $plan = array_key_exists('plan', $options) ? $options['plan'] : aaPlan();
        $subscription = Subscription::factory()->create(array_filter([
            'therapist_id' => $user->id,
            'plan_id' => $plan?->id,
            'status' => $options['status'] ?? 'active',
            'is_grace' => $options['grace'] ?? false,
            'created_at' => $options['subscription_created_at'] ?? null,
        ], static fn (mixed $value): bool => $value !== null));

        if (($options['payment'] ?? null) !== null) {
            Payment::factory()->paid()->create([
                'subscription_id' => $subscription->id,
                'payment_provider' => $options['payment'] === 'demo' ? 'demo' : 'whish',
                'currency' => 'USD',
                'amount' => 50,
                'paid_at' => $options['paid_at'] ?? now(),
            ]);
        }

        return [$user, $profile, $subscription];
    }
}

if (! function_exists('aaFreezeNow')) {
    function aaFreezeNow(string $local = '2026-10-12 12:00:00'): CarbonInterface
    {
        $now = \Carbon\Carbon::parse($local, 'Asia/Beirut');
        \Carbon\Carbon::setTestNow($now);

        return $now;
    }
}

if (! function_exists('aaAppointment')) {
    function aaAppointment(User $therapist, string $date, string $time = '10:00:00', string $status = 'completed', string $source = 'therapist'): \App\Domains\Appointments\Models\AppointmentSchedule
    {
        $patient = aaPatient($therapist);
        $appointment = \App\Domains\Appointments\Models\AppointmentSchedule::factory()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'date' => $date,
            'time' => $time,
            'status' => $status,
        ]);
        if ($status === 'completed' && $source !== 'none') {
            \Illuminate\Support\Facades\DB::table('appointment_status_events')->insert([
                'appointment_schedule_id' => $appointment->id,
                'therapist_id' => $therapist->id,
                'from_status' => 'scheduled',
                'to_status' => 'completed',
                'source' => $source,
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
        }

        return $appointment;
    }
}

if (! function_exists('aaSection')) {
    /** @return array<string, mixed> */
    function aaSection(string $key, string $preset = '30_days', array $filters = []): array
    {
        $service = app(\App\Domains\Analytics\Admin\Services\AdminAnalyticsService::class);
        $period = $service->buildFilter($preset, $filters['from'] ?? '', $filters['to'] ?? '', $filters['compare'] ?? true, $filters['plan'] ?? null, $filters['therapist'] ?? null);

        return $service->section($key, $period)['view'];
    }
}

if (! function_exists('aaPatient')) {
    /**
     * Links a patient account to a therapist without PatientFactory, whose
     * definition creates an extra therapist profile on every call.
     */
    function aaPatient(User $therapist, ?CarbonInterface $createdAt = null, ?User $account = null): \App\Domains\Patients\Models\Patient
    {
        $account ??= User::factory()->patient()->create(['phone' => '+9617'.random_int(1000000, 9999999)]);
        $stamp = $createdAt ?? now();

        $id = \Illuminate\Support\Facades\DB::table('patients')->insertGetId([
            'user_id' => $account->id,
            'therapist_id' => $therapist->id,
            'file_no' => 'P-'.uniqid(),
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        return \App\Domains\Patients\Models\Patient::query()->findOrFail($id);
    }
}
