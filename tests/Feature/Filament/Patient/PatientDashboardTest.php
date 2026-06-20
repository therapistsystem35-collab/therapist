<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Dashboard;
use App\Filament\Patient\Pages\Reports;
use App\Filament\Patient\Pages\TherapistFiles;
use Livewire\Livewire;

// ─────────────────────────────────────────────────────────────────────────────
// Shared helpers
// ─────────────────────────────────────────────────────────────────────────────

function dashboardTherapist(): array
{
    $user    = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function dashboardPatient(array $overrides = []): array
{
    ['profile' => $profile] = dashboardTherapist();
    $patientUser = User::factory()->patient()->create(array_merge(['is_active' => true], $overrides));
    $patient     = Patient::factory()->create([
        'user_id'               => $patientUser->id,
        'therapist_id'          => $profile->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    return ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile];
}

function futureAppointment(int $patientId, int $therapistProfileId, string $date = null): AppointmentSchedule
{
    return AppointmentSchedule::create([
        'therapist_id' => $therapistProfileId,
        'patient_id'   => $patientId,
        'date'         => $date ?? now()->addDays(3)->toDateString(),
        'time'         => '10:00:00',
        'duration'     => 60,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => AppointmentStatus::Scheduled->value,
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────
// Single therapist relationship
// ─────────────────────────────────────────────────────────────────────────────

describe('single therapist relationship', function (): void {
    it('shows no therapist selector when the patient has only one relationship', function (): void {
        ['user' => $patientUser] = dashboardPatient();

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertDontSee('My therapists');
    });

    it('shows dashboard stats from the single relationship directly', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        futureAppointment((int) $patient->id, (int) $profile->id);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSee('Next appointment')
            ->assertSee('Reports available')
            ->assertSee('Account status');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Multiple therapist relationships
// ─────────────────────────────────────────────────────────────────────────────

describe('multiple therapist relationships', function (): void {
    it('shows the therapist selector when the patient has more than one relationship', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);

        ['profile' => $p1] = dashboardTherapist();
        ['profile' => $p2] = dashboardTherapist();

        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p1->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p2->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSee('My therapists');
    });

    it('switching selector card changes the selected patient id', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);

        ['profile' => $p1] = dashboardTherapist();
        ['profile' => $p2] = dashboardTherapist();

        $patient1 = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p1->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);
        $patient2 = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p2->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSet('selectedPatientId', (int) $patient1->id)
            ->call('selectPatient', (int) $patient2->id)
            ->assertSet('selectedPatientId', (int) $patient2->id);
    });

    it('ignores selectPatient calls for patient ids not in the visible set', function (): void {
        ['user' => $patientUser, 'patient' => $patient] = dashboardPatient();

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSet('selectedPatientId', (int) $patient->id)
            ->call('selectPatient', 99999)
            ->assertSet('selectedPatientId', (int) $patient->id);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Guardian viewing a linked child
// ─────────────────────────────────────────────────────────────────────────────

describe('guardian viewing a child account', function (): void {
    it('shows the guardian indicator with the child first name', function (): void {
        $childUser    = User::factory()->patient()->create(['first_name' => 'Mia', 'is_active' => true]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();

        $patient = Patient::factory()->create([
            'user_id'      => $childUser->id,
            'therapist_id' => $profile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $patient->id,
        ]);

        $this->actingAs($guardianUser);

        Livewire::test(Dashboard::class)
            ->assertSee('Viewing: Mia');
    });

    it('does not show the guardian indicator when viewing the patient own account', function (): void {
        ['user' => $patientUser] = dashboardPatient();

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertDontSee("Viewing:");
    });

    it('shows the correct patient data when the guardian selects a linked child', function (): void {
        $childUser    = User::factory()->patient()->create(['is_active' => true]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();

        $patient = Patient::factory()->create([
            'user_id'               => $childUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $patient->id,
        ]);

        $this->actingAs($guardianUser);

        $component = Livewire::test(Dashboard::class);
        $component->assertSet('selectedPatientId', (int) $patient->id);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Guardian who is also a patient themselves
// ─────────────────────────────────────────────────────────────────────────────

describe('guardian who is also a patient', function (): void {
    it('sees both their own therapist card and the child card in the selector', function (): void {
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        $childUser    = User::factory()->patient()->create(['is_active' => true]);

        ['profile' => $ownProfile]   = dashboardTherapist();
        ['profile' => $childProfile] = dashboardTherapist();

        // Guardian has their own patient relationship.
        Patient::factory()->create([
            'user_id'      => $guardianUser->id,
            'therapist_id' => $ownProfile->id,
        ]);

        // Child's patient relationship.
        $childPatient = Patient::factory()->create([
            'user_id'      => $childUser->id,
            'therapist_id' => $childProfile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $childPatient->id,
        ]);

        $this->actingAs($guardianUser);

        $component = Livewire::test(Dashboard::class);

        // Selector shown because there are 2 visible patients.
        $component->assertSee('My therapists');

        // Both therapist names should be present in the rendered output.
        $component
            ->assertSee($ownProfile->user->first_name)
            ->assertSee($childProfile->user->first_name);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Next appointment stat
// ─────────────────────────────────────────────────────────────────────────────

describe('next appointment stat', function (): void {
    it('shows the appointment date when a future scheduled appointment exists', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        $appt = futureAppointment((int) $patient->id, (int) $profile->id, now()->addDays(5)->toDateString());

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSee($appt->date->format('M j'));
    });

    it('shows — in the stat strip when no future appointment exists', function (): void {
        ['user' => $patientUser] = dashboardPatient();

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSee('—');
    });

    it('ignores past and cancelled appointments', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        // Past appointment (yesterday).
        AppointmentSchedule::create([
            'therapist_id' => $profile->id,
            'patient_id'   => $patient->id,
            'date'         => now()->subDays(1)->toDateString(),
            'time'         => '10:00:00',
            'duration'     => 60,
            'type'         => AppointmentType::FollowUp->value,
            'status'       => AppointmentStatus::Scheduled->value,
        ]);

        // Cancelled future appointment.
        AppointmentSchedule::create([
            'therapist_id' => $profile->id,
            'patient_id'   => $patient->id,
            'date'         => now()->addDays(2)->toDateString(),
            'time'         => '10:00:00',
            'duration'     => 60,
            'type'         => AppointmentType::FollowUp->value,
            'status'       => AppointmentStatus::Cancelled->value,
        ]);

        $this->actingAs($patientUser);

        // No real upcoming scheduled appointment → stat shows —.
        Livewire::test(Dashboard::class)
            ->assertSee('—');
    });

    it('shows appointment full date and time in the detail card', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        $appt = futureAppointment((int) $patient->id, (int) $profile->id);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->assertSee($appt->date->format('l, F j, Y'))
            ->assertSee($appt->type->label());
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Account status stat
// ─────────────────────────────────────────────────────────────────────────────

describe('account status stat reflects reports_access_status', function (): void {
    it('shows Active for approved status', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)->assertSee('Active');
    });

    it('shows Active for not_applicable status', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)->assertSee('Active');
    });

    it('shows Pending approval for pending status', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true, 'account_claimed_at' => now()]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)->assertSee('Pending approval');
    });

    it('shows Limited access for declined status', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)->assertSee('Limited access');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// My Files page — list, cards, and detail navigation
// ─────────────────────────────────────────────────────────────────────────────

describe('My Files page — list and navigation', function (): void {
    it('renders the My Files title and heading', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('My Files')
            ->assertDontSee('My Reports');
    });

    it('shows therapist type on unified relationship cards', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Physical Therapist');
    });
});

describe('My Files page — approved relationship', function (): void {
    it('shows View on the list card instead of the empty state', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('View')
            ->assertSee('Access approved')
            ->assertDontSee('No reports yet');
    });

    it('shows the empty state on the therapist detail page without Waiting for therapist', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['user' => $therapistUser, 'profile' => $profile] = dashboardTherapist();
        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(TherapistFiles::class, ['patient' => $patient->id])
            ->assertSee('No reports yet')
            ->assertSee('Reports are shared by your therapist')
            ->assertSee('Back to My Files')
            ->assertSee($therapistUser->first_name)
            ->assertDontSee('Waiting for therapist');
    });
});

describe('My Files page — pending relationship', function (): void {
    it('shows Approve and Decline on the unified card and they still work', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();

        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
            'pending_since'         => now()->subDays(2),
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Your therapist has requested access to share reports with you.')
            ->assertSee('remaining to approve')
            ->assertSee('Approve')
            ->assertSee('Decline')
            ->assertSeeHtml('wire:click="declineAccess(' . (int) $patient->id . ')"')
            ->assertSeeHtml('wire:click="approveAccess(' . (int) $patient->id . ')"')
            ->call('approveAccess', (int) $patient->id)
            ->assertSee('View')
            ->assertDontSee('Your therapist has requested access to share reports with you.');

        expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// My Files page — declined relationship
// ─────────────────────────────────────────────────────────────────────────────

describe('My Files page — declined relationship', function (): void {
    it('shows the dismissed-state row with "You declined access" text', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('You declined access')
            ->assertSee('Access declined')
            ->assertDontSee('View');
    });

    it('does not show a countdown or approve/decline buttons for declined relationship', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
            'pending_since'         => now()->subHours(2),
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertDontSee('remaining to approve')
            ->assertDontSee('Approve')
            ->assertDontSee('Decline');
    });

    it('shows Waiting for therapist for not_applicable (no pending/approved/declined)', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Waiting for therapist');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Ownership guards on public Livewire methods
// ─────────────────────────────────────────────────────────────────────────────

describe('Dashboard::nextAppointmentForPatient ownership guard', function (): void {
    it('returns null when the patient id is not owned and has no guardian link', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();
        ['patient' => $otherPatient, 'profile' => $otherProfile] = dashboardPatient();

        futureAppointment((int) $otherPatient->id, (int) $otherProfile->id);

        $this->actingAs($patientUser);

        $result = Livewire::test(Dashboard::class)
            ->instance()
            ->nextAppointmentForPatient((int) $otherPatient->id);

        expect($result)->toBeNull();
    });

    it('returns the appointment for the users own patient id', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        $appt = futureAppointment((int) $patient->id, (int) $profile->id);

        $this->actingAs($patientUser);

        $result = Livewire::test(Dashboard::class)
            ->instance()
            ->nextAppointmentForPatient((int) $patient->id);

        expect($result)->not->toBeNull()
            ->and((int) $result->id)->toBe((int) $appt->id);
    });

    it('returns the appointment for a patient id visible via guardian link', function (): void {
        $childUser    = User::factory()->patient()->create(['is_active' => true]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();

        $patient = Patient::factory()->create([
            'user_id'      => $childUser->id,
            'therapist_id' => $profile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $patient->id,
        ]);

        $appt = futureAppointment((int) $patient->id, (int) $profile->id);

        $this->actingAs($guardianUser);

        $result = Livewire::test(Dashboard::class)
            ->instance()
            ->nextAppointmentForPatient((int) $patient->id);

        expect($result)->not->toBeNull()
            ->and((int) $result->id)->toBe((int) $appt->id);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// is_active regression (Correction B)
// ─────────────────────────────────────────────────────────────────────────────

describe('is_active = false blocks patient portal access', function (): void {
    it('redirects an inactive patient away from /patient-dashboard', function (): void {
        ['user' => $patientUser, 'patient' => $patient] = dashboardPatient();
        $patientUser->update(['is_active' => false]);

        $this->actingAs($patientUser);

        $this->get('/patient-dashboard')
            ->assertRedirect('/login');
    });
});
