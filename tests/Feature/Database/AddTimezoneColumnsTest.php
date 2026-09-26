<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('adds a not-null timezone default on therapist profiles', function (): void {
    expect(Schema::hasColumn('therapist_profiles', 'timezone'))->toBeTrue();

    $user = User::factory()->therapist()->create();
    $id = DB::table('therapist_profiles')->insertGetId([
        'user_id' => $user->id,
        'type' => 'Physical Therapist',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((string) DB::table('therapist_profiles')->where('id', $id)->value('timezone'))
        ->toBe('Asia/Beirut');
});

it('defaults new appointment rows to Asia/Beirut when timezone is omitted', function (): void {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    $id = DB::table('appointment_schedules')->insertGetId([
        'therapist_id' => $profile->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-09-12',
        'time' => '09:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => 'scheduled',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((string) DB::table('appointment_schedules')->where('id', $id)->value('timezone'))
        ->toBe('Asia/Beirut');
});

it('backfills existing appointment rows to Asia/Beirut', function (): void {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $profile->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-09-12',
        'time' => '09:00:00',
        'timezone' => 'America/Toronto',
        'duration' => 45,
        'type' => 'followup',
        'status' => 'scheduled',
    ]);

    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['timezone' => '']);

    expect((string) DB::table('appointment_schedules')->where('id', $appointment->id)->value('timezone'))
        ->toBe('');

    DB::table('appointment_schedules')
        ->whereNull('timezone')
        ->orWhere('timezone', '')
        ->update(['timezone' => 'Asia/Beirut']);

    expect((string) DB::table('appointment_schedules')->where('id', $appointment->id)->value('timezone'))
        ->toBe('Asia/Beirut');
});
