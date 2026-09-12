<?php

declare(strict_types=1);

use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeDeactivateTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function makeDeactivatePatient(): array
{
    ['profile' => $profile] = makeDeactivateTherapist();

    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'is_active' => true,
    ]);

    return [
        'patientUser' => $patientUser,
        'patient' => $patient,
        'profile' => $profile,
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// PatientService — deactivatePatient / reactivatePatient
// ─────────────────────────────────────────────────────────────────────────────

describe('PatientService — deactivatePatient', function (): void {
    it('sets patients.is_active = false in the DB', function (): void {
        ['patient' => $patient, 'profile' => $profile] = makeDeactivatePatient();

        app(IPatientService::class)->deactivatePatient((int) $patient->id, (int) $profile->user_id);

        $raw = (bool) DB::table('patients')->where('id', $patient->id)->value('is_active');
        expect($raw)->toBeFalse()
            ->and($patient->fresh()->is_active)->toBeFalse();
    });

    it('sets users.is_active = false', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'profile' => $profile] = makeDeactivatePatient();

        app(IPatientService::class)->deactivatePatient((int) $patient->id, (int) $profile->user_id);

        $patientUser->refresh();
        expect((bool) $patientUser->is_active)->toBeFalse();
    });
});

describe('PatientService — reactivatePatient', function (): void {
    it('sets patients.is_active = true in the DB', function (): void {
        ['patient' => $patient, 'profile' => $profile] = makeDeactivatePatient();

        DB::table('patients')->where('id', $patient->id)->update(['is_active' => false]);
        DB::table('users')->where('id', $patient->user_id)->update(['is_active' => false]);

        app(IPatientService::class)->reactivatePatient((int) $patient->id, (int) $profile->user_id);

        $raw = (bool) DB::table('patients')->where('id', $patient->id)->value('is_active');
        expect($raw)->toBeTrue()
            ->and($patient->fresh()->is_active)->toBeTrue();
    });

    it('sets users.is_active = true', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'profile' => $profile] = makeDeactivatePatient();

        DB::table('patients')->where('id', $patient->id)->update(['is_active' => false]);
        $patientUser->update(['is_active' => false]);

        app(IPatientService::class)->reactivatePatient((int) $patient->id, (int) $profile->user_id);

        $patientUser->refresh();
        expect((bool) $patientUser->is_active)->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// LoginResponse — deactivated patient is blocked
// ─────────────────────────────────────────────────────────────────────────────

describe('LoginResponse — deactivated patient cannot log in', function (): void {
    it('redirects to /login with suspension error when users.is_active = false', function (): void {
        $patientUser = User::factory()->patient()->create([
            'email' => 'deactivated-patient@test.theralink',
            'is_active' => false,
            'password' => bcrypt('password'),
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => 'deactivated-patient@test.theralink',
            'password' => 'password',
        ]));

        // User must NOT be authenticated after the POST.
        $this->assertGuest();
        $response->assertRedirect('/login');
        $response->assertSessionHas('error');
    });

    it('redirects to patient-dashboard when users.is_active = true after reactivation', function (): void {
        $patientUser = User::factory()->patient()->create([
            'email' => 'active-patient@test.theralink',
            'is_active' => true,
            'password' => bcrypt('password'),
            'account_claimed_at' => now(),
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => 'active-patient@test.theralink',
            'password' => 'password',
        ]));

        $response->assertRedirect('/patient-dashboard');
    });
});
