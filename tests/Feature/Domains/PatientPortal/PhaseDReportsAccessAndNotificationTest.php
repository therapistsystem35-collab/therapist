<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Notifications\Models\Notification;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function phaseDMakeTherapist(string $first = 'Sam', string $last = 'Therapist'): array
{
    $user = User::factory()->therapist()->create([
        'first_name' => $first,
        'last_name' => $last,
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function phaseDMakePendingPatient(?string $pendingSince = null): array
{
    ['profile' => $profile] = phaseDMakeTherapist();
    $patientUser = User::factory()->patient()->create(['account_claimed_at' => now()]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => $pendingSince ?? now()->subDays(8),
    ]);

    return ['patient' => $patient, 'patientUser' => $patientUser, 'profile' => $profile];
}

describe('AutoDeclineStalePendingReportsAccessJob', function (): void {
    it('auto-declines pending rows older than 7 days', function (): void {
        ['patient' => $patient] = phaseDMakePendingPatient(now()->subDays(8)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle(app(\App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction::class));

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);
    });

    it('writes patient.reports_access_auto_declined audit events for stale rows', function (): void {
        ['patient' => $patient] = phaseDMakePendingPatient(now()->subDays(8)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle(app(\App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction::class));

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_auto_declined')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('leaves pending rows younger than 7 days unchanged', function (): void {
        ['patient' => $patient] = phaseDMakePendingPatient(now()->subDays(3)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle(app(\App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction::class));

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });
});

describe('Reports page — 7-day pending approval UI', function (): void {
    it('shows approve and decline within the 7-day window', function (): void {
        ['patientUser' => $patientUser] = phaseDMakePendingPatient(now()->subDays(3)->toDateTimeString());
        $row = collect($this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()->json('data.relationships'))
            ->firstWhere('status', 'pending');

        expect($row['expired'])->toBeFalse()
            ->and($row['countdownValue'])->toBe(4)
            ->and($row['countdownUnit'])->toBe('day');
    });

    it('shows Expired and hides actions after 7 days', function (): void {
        ['patientUser' => $patientUser] = phaseDMakePendingPatient(now()->subDays(8)->toDateTimeString());
        $row = collect($this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()->json('data.relationships'))
            ->firstWhere('status', 'pending');

        expect($row['expired'])->toBeTrue()
            ->and($row['countdownValue'])->toBeNull()
            ->and($row['countdownUnit'])->toBeNull();
    });
});

describe('new therapist link notification', function (): void {
    it('creates an unread notification with the therapist name when linking an existing user to a second therapist', function (): void {
        ['user' => $t1User, 'profile' => $p1] = phaseDMakeTherapist('Alice', 'Adams');
        ['user' => $t2User, 'profile' => $p2] = phaseDMakeTherapist('Bob', 'Baker');

        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);

        app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t1User->id,
                firstName: 'Test',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: null,
            ),
            (int) $p1->user_id,
            (int) $patientUser->id,
        );

        app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t2User->id,
                firstName: 'Test',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: null,
            ),
            (int) $p2->user_id,
            (int) $patientUser->id,
        );

        $notification = Notification::query()
            ->where('to_user_id', $patientUser->id)
            ->where('type', 'therapist_linked')
            ->sole();

        expect($notification->status)->toBe('unread')
            ->and($notification->message)->toContain('Dr. Bob Baker')
            ->and($notification->message)->toContain('added to your care team');
    });

    it('does not create a notification for the first therapist relationship', function (): void {
        ['user' => $t1User, 'profile' => $p1] = phaseDMakeTherapist();

        app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t1User->id,
                firstName: 'Brand',
                middleName: null,
                lastName: 'New',
                dateOfBirth: '1990-01-01',
                gender: 'female',
                phone: '+96170111222',
            ),
            (int) $p1->user_id,
        );

        expect(Notification::query()->where('type', 'therapist_linked')->count())->toBe(0);
    });

    it('surfaces the notification on the patient dashboard on next visit', function (): void {
        ['user' => $t1User, 'profile' => $p1] = phaseDMakeTherapist();
        ['user' => $t2User, 'profile' => $p2] = phaseDMakeTherapist('Carla', 'Clark');

        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);

        app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t1User->id,
                firstName: 'Portal',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: '+96170333444',
            ),
            (int) $p1->user_id,
            (int) $patientUser->id,
        );

        app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t2User->id,
                firstName: 'Portal',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: '+96170333444',
            ),
            (int) $p2->user_id,
            (int) $patientUser->id,
        );

        $this->actingAs($patientUser)
            ->getJson('/api/patient/home')
            ->assertOk()
            ->assertJsonFragment(['title' => 'New therapist on your care team'])
            ->assertJsonFragment(['message' => 'Dr. Carla Clark has been added to your care team.']);
    });
});

describe('regression — reports access and treatment timing unchanged', function (): void {
    it('auto-approves report access for the first therapist relationship', function (): void {
        ['user' => $t1User, 'profile' => $p1] = phaseDMakeTherapist();
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => now()]);

        $patient = app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t1User->id,
                firstName: 'First',
                middleName: null,
                lastName: 'Link',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: '+96170444555',
            ),
            (int) $p1->user_id,
            (int) $patientUser->id,
        );

        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });

    it('allows scheduling immediately after a second-therapist link without report approval', function (): void {
        ['user' => $t1User, 'profile' => $p1] = phaseDMakeTherapist();
        ['user' => $t2User, 'profile' => $p2] = phaseDMakeTherapist();

        $patientUser = User::factory()->patient()->create(['account_claimed_at' => now()]);

        app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t1User->id,
                firstName: 'Treat',
                middleName: null,
                lastName: 'Now',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: '+96170555666',
            ),
            (int) $p1->user_id,
            (int) $patientUser->id,
        );

        $secondPatient = app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t2User->id,
                firstName: 'Treat',
                middleName: null,
                lastName: 'Now',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: '+96170555666',
            ),
            (int) $p2->user_id,
            (int) $patientUser->id,
        );

        expect($secondPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);

        $appointment = AppointmentSchedule::query()->create([
            'patient_id' => $secondPatient->id,
            'therapist_id' => $p2->user_id,
            'date' => now()->addDay()->toDateString(),
            'time' => '10:00:00',
            'status' => 'scheduled',
            'type' => 'followup',
        ]);

        expect($appointment)->not->toBeNull()
            ->and((int) $appointment->patient_id)->toBe((int) $secondPatient->id);
    });
});
