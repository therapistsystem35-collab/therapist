<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Reports;
use App\Filament\Patient\Pages\TherapistDetail;
use Livewire\Livewire;

function dashboardTherapist(array $userOverrides = []): array
{
    $user    = User::factory()->therapist()->create($userOverrides);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function dashboardPatient(array $overrides = []): array
{
    ['profile' => $profile] = dashboardTherapist();
    $patientUser = User::factory()->patient()->create(array_merge(['is_active' => true], $overrides));
    $patient     = Patient::factory()->create([
        'user_id'               => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    return ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile];
}

describe('My Files landing — stats strip', function (): void {
    it('shows connected, active, and total file counts', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        Injury::factory()->forPatient($patient)->create(['status' => 'active']);

        PatientDocument::query()->create([
            'user_id'             => $patientUser->id,
            'uploaded_by'         => $profile->user_id,
            'file_path'           => 'patients/1/doc.pdf',
            'file_name'           => 'doc.pdf',
            'file_type'           => 'pdf',
            'file_size'           => 512,
            'formatted_file_size' => '512 B',
            'file_hash'           => hash('sha256', 'doc'),
            'category'            => null,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Therapist')
            ->assertSee('With active care')
            ->assertSee('Files')
            ->assertSet('connectedTherapistCount', 1)
            ->assertSet('activeTherapistCount', 1)
            ->assertSet('totalFilesCount', 1);
    });

    it('counts two connected therapists and one active when only one has an open case', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);

        ['profile' => $p1] = dashboardTherapist();
        ['profile' => $p2] = dashboardTherapist();

        $patient1 = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p1->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p2->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        Injury::factory()->forPatient($patient1)->create(['status' => 'active']);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSet('connectedTherapistCount', 2)
            ->assertSet('activeTherapistCount', 1);
    });
});

describe('My Files landing — therapist cards', function (): void {
    it('lists every therapist with name, type, and contact in the grid', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);

        ['user' => $t1User, 'profile' => $p1] = dashboardTherapist();
        ['user' => $t2User, 'profile' => $p2] = dashboardTherapist();

        $t1User->update(['phone' => '+96171111111', 'email' => 'alice@example.com']);
        $t2User->update(['phone' => '+96172222222', 'email' => 'bob@example.com']);

        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p1->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p2->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Your care team')
            ->assertSee('Contact therapist')
            ->assertSee($t1User->first_name)
            ->assertSee($t2User->first_name)
            ->assertSee('Physical Therapist')
            ->assertSee('+961 71 111 111')
            ->assertSee('alice@example.com')
            ->assertSee('+961 72 222 222')
            ->assertSee('bob@example.com')
            ->assertSeeHtml('class="pt-therapist-card-type"')
            ->assertSeeHtml('class="pt-therapist-card-contact"');
    });

    it('shows active and inactive badges based on open injuries', function (): void {
        ['user' => $patientUser, 'patient' => $patient] = dashboardPatient();

        Injury::factory()->forPatient($patient)->create(['status' => 'active']);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Active');
    });

    it('shows inactive badge when the relationship has no open injuries', function (): void {
        ['user' => $patientUser, 'patient' => $patient] = dashboardPatient();

        Injury::factory()->forPatient($patient)->create(['status' => 'closed']);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Inactive');
    });
});

describe('guardian viewing a child account', function (): void {
    it('shows the guardian indicator with the child first name', function (): void {
        $childUser    = User::factory()->patient()->create(['first_name' => 'Mia', 'is_active' => true]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();

        $patient = Patient::factory()->create([
            'user_id'      => $childUser->id,
            'therapist_id' => $profile->user_id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $patient->id,
        ]);

        $this->actingAs($guardianUser);

        Livewire::test(Reports::class)
            ->assertSee('Viewing: Mia');
    });

    it('does not show the guardian indicator when viewing the patient own account', function (): void {
        ['user' => $patientUser] = dashboardPatient();

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertDontSee('Viewing:');
    });

    it('includes the linked child in visible patients for a guardian', function (): void {
        $childUser    = User::factory()->patient()->create(['is_active' => true]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();

        $patient = Patient::factory()->create([
            'user_id'               => $childUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $patient->id,
        ]);

        $this->actingAs($guardianUser);

        $visibleIds = Livewire::test(Reports::class)
            ->get('visiblePatients')
            ->pluck('id')
            ->all();

        expect($visibleIds)->toContain((int) $patient->id);
    });
});

describe('guardian who is also a patient', function (): void {
    it('lists both therapists when guardian has their own relationship and a ward', function (): void {
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);
        $childUser    = User::factory()->patient()->create(['is_active' => true]);

        ['profile' => $ownProfile]   = dashboardTherapist();
        ['profile' => $childProfile] = dashboardTherapist();

        Patient::factory()->create([
            'user_id'               => $guardianUser->id,
            'therapist_id' => $ownProfile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $childPatient = Patient::factory()->create([
            'user_id'               => $childUser->id,
            'therapist_id' => $childProfile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id'       => $childPatient->id,
        ]);

        $this->actingAs($guardianUser);

        Livewire::test(Reports::class)
            ->assertSee('Your care team')
            ->assertSee($ownProfile->user->first_name)
            ->assertSee($childProfile->user->first_name);
    });
});

describe('care team notice dismissal', function (): void {
    it('hides a dismissed notice on reload and keeps an undismissed notice for another relationship', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true, 'account_claimed_at' => now()]);

        ['user' => $t1User, 'profile' => $p1] = dashboardTherapist();
        ['user' => $t2User, 'profile' => $p2] = dashboardTherapist();

        $t1User->update(['first_name' => 'Alice', 'last_name' => 'Adams']);
        $t2User->update(['first_name' => 'Bob', 'last_name' => 'Baker']);
        $p1->load('user');
        $p2->load('user');

        $patient1 = Patient::factory()->create([
            'user_id'      => $patientUser->id,
            'therapist_id' => $p1->user_id,
        ]);
        $patient2 = Patient::factory()->create([
            'user_id'      => $patientUser->id,
            'therapist_id' => $p2->user_id,
        ]);

        \App\Domains\Notifications\Models\Notification::query()->create([
            'from_user_id' => (int) $t1User->id,
            'to_user_id'   => (int) $patientUser->id,
            'title'        => 'New therapist on your care team',
            'message'      => 'Dr. Alice Adams has been added to your care team.',
            'type'         => 'therapist_linked',
            'status'       => 'unread',
        ]);
        \App\Domains\Notifications\Models\Notification::query()->create([
            'from_user_id' => (int) $t2User->id,
            'to_user_id'   => (int) $patientUser->id,
            'title'        => 'New therapist on your care team',
            'message'      => 'Dr. Bob Baker has been added to your care team.',
            'type'         => 'therapist_linked',
            'status'       => 'unread',
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Dr. Alice Adams has been added to your care team.')
            ->assertSee('Dr. Bob Baker has been added to your care team.')
            ->call('dismissCareTeamNotice', (int) $patient1->id)
            ->assertDontSee('Dr. Alice Adams has been added to your care team.')
            ->assertSee('Dr. Bob Baker has been added to your care team.');

        expect($patient1->fresh()->care_team_notice_dismissed_at)->not->toBeNull()
            ->and($patient2->fresh()->care_team_notice_dismissed_at)->toBeNull();

        Livewire::test(Reports::class)
            ->assertDontSee('Dr. Alice Adams has been added to your care team.')
            ->assertSee('Dr. Bob Baker has been added to your care team.');
    });
});

describe('Reports::dismissCareTeamNotice ownership guard', function (): void {
    it('does not dismiss a patient id outside the visible set', function (): void {
        ['user' => $patientUser] = dashboardPatient();
        ['patient' => $otherPatient] = dashboardPatient();

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->call('dismissCareTeamNotice', (int) $otherPatient->id);

        expect($otherPatient->fresh()->care_team_notice_dismissed_at)->toBeNull();
    });

    it('persists dismissal for a visible patient id', function (): void {
        ['user' => $patientUser, 'patient' => $patient, 'profile' => $profile] = dashboardPatient();

        \App\Domains\Notifications\Models\Notification::query()->create([
            'from_user_id' => (int) $profile->user->id,
            'to_user_id'   => (int) $patientUser->id,
            'title'        => 'New therapist on your care team',
            'message'      => 'Dr. Test Therapist has been added to your care team.',
            'type'         => 'therapist_linked',
            'status'       => 'unread',
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->call('dismissCareTeamNotice', (int) $patient->id)
            ->assertDontSee('Dr. Test Therapist has been added to your care team.');

        expect($patient->fresh()->care_team_notice_dismissed_at)->not->toBeNull();
    });
});

describe('My Files page — list and navigation', function (): void {
    it('renders the Home title and care team heading', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Your treatment')
            ->assertSee('Home')
            ->assertDontSee('My Reports')
            ->assertDontSee('Dashboard');
    });

    it('shows therapist type on unified relationship cards', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Physical Therapist');
    });
});

describe('My Files page — approved relationship', function (): void {
    it('shows View treatment and case count on the approved card', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        Injury::factory()->forPatient($patient)->create();

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('View treatment')
            ->assertSee('1 case on record')
            ->assertSee('Access approved')
            ->assertDontSee('Waiting for therapist');
    });

    it('shows View past record when approved with closed cases only', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = dashboardTherapist();
        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        Injury::factory()->forPatient($patient)->closed()->create();

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('1 case on record')
            ->assertSee('View past record')
            ->assertDontSee('No records yet');
    });

    it('shows cases on the therapist detail page', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['user' => $therapistUser, 'profile' => $profile] = dashboardTherapist();
        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        Injury::factory()->forPatient($patient)->create(['title' => 'Knee rehab']);

        $this->actingAs($patientUser);

        Livewire::test(TherapistDetail::class, ['encryptedPatientId' => EncryptedId::encode($patient->id)])
            ->assertSee('Treatment cases')
            ->assertSee('Knee rehab')
            ->assertSee('View sessions & progress')
            ->assertSee('Home')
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
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
            'pending_since'         => now()->subDays(2),
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('remaining to approve')
            ->assertSee('Approve')
            ->assertSee('Decline')
            ->assertSeeHtml('wire:click="declineAccess(' . (int) $patient->id . ')"')
            ->assertSeeHtml('wire:click="approveAccess(' . (int) $patient->id . ')"')
            ->call('approveAccess', (int) $patient->id)
            ->assertSee('No records yet')
            ->assertSeeHtml('tl-empty-state')
            ->assertDontSee('View past record')
            ->assertDontSeeHtml('wire:click="approveAccess(' . (int) $patient->id . ')"');

        expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });
});

describe('My Files page — declined relationship', function (): void {
    it('hides declined therapist cards from the patient portal', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['user' => $therapistUser, 'profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSet('connectedTherapistCount', 1)
            ->assertDontSee($therapistUser->first_name)
            ->assertDontSee('Access declined')
            ->assertDontSee('Unavailable');
    });

    it('still shows approved therapists when another relationship is declined', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);

        ['user' => $approvedUser, 'profile' => $p1] = dashboardTherapist(['first_name' => 'Visibletherapist']);
        ['user' => $declinedUser, 'profile' => $p2] = dashboardTherapist(['first_name' => 'Hiddentherapist']);

        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p1->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p2->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSet('connectedTherapistCount', 2)
            ->assertSee($approvedUser->first_name)
            ->assertSee('No records yet')
            ->assertDontSee('View past record')
            ->assertDontSee($declinedUser->first_name);
    });

    it('shows Approve and Decline when a second therapist is not_applicable but account is claimed', function (): void {
        $patientUser = User::factory()->patient()->create([
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        ['user' => $t1User, 'profile' => $p1] = dashboardTherapist();
        ['user' => $t2User, 'profile' => $p2] = dashboardTherapist();

        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p1->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id'          => $p2->user_id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSet('connectedTherapistCount', 2)
            ->assertSee($t1User->first_name)
            ->assertSee($t2User->first_name)
            ->assertSee('Access approved')
            ->assertSee('Approve')
            ->assertSee('Decline')
            ->assertSee('Pending approval')
            ->assertDontSee('Awaiting access');
    });

    it('shows Waiting for therapist only when the account is not yet claimed', function (): void {
        $patientUser = User::factory()->patient()->create([
            'is_active' => true,
            'account_claimed_at' => null,
        ]);
        ['profile' => $profile] = dashboardTherapist();
        Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Waiting for therapist')
            ->assertSee('Awaiting access')
            ->assertDontSeeHtml('wire:click="approveAccess');
    });
});

describe('is_active = false blocks patient portal access', function (): void {
    it('redirects an inactive patient away from /patient-dashboard', function (): void {
        ['user' => $patientUser] = dashboardPatient();
        $patientUser->update(['is_active' => false]);

        $this->actingAs($patientUser);

        $this->get('/patient-dashboard')
            ->assertRedirect('/login');
    });
});
