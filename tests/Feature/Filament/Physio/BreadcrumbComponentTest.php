<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

function breadcrumbPhysioTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

/**
 * Patient whose display name includes an apostrophe so assertSee must match Blade escaping.
 */
function breadcrumbPatient(int $therapistUserId): Patient
{
    $user = User::factory()->patient()->create([
        'first_name' => 'Katherine',
        'middle_name' => null,
        'last_name' => "O'Keefe",
        'phone' => '+961'.fake()->unique()->numerify('#######'),
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistUserId,
    ]);

    linkPatientToTherapist($patient, $therapistUserId);

    return $patient->load('user');
}

it('renders unified breadcrumb on patient profile with patients link and current name', function (): void {
    $user = breadcrumbPhysioTherapist();
    $patient = breadcrumbPatient((int) $user->id);
    $patientName = \App\Domains\Patients\Presenters\PatientPresenter::fullName($patient);

    expect($patientName)->toBe("Katherine O'Keefe");

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->assertSuccessful()
        ->assertSee('tl-breadcrumb', false)
        ->assertSee('tl-breadcrumb__link', false)
        ->assertSee('tl-breadcrumb__current', false)
        ->assertSee('Patients', false)
        ->assertSee($patientName)
        ->assertSee(PatientsList::getUrl(panel: 'physio'), false)
        ->assertDontSee('mh-breadcrumb', false)
        ->assertDontSee('pcd-breadcrumb', false);
});

it('builds a three-segment medical history breadcrumb trail with profile link', function (): void {
    $user = breadcrumbPhysioTherapist();
    $patient = breadcrumbPatient((int) $user->id);
    $encryptedPatientId = EncryptedId::encode((int) $patient->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => $encryptedPatientId])
        ->test(PatientMedicalHistory::class)
        ->assertSuccessful()
        ->assertSee('tl-breadcrumb', false)
        ->assertSee('Patients', false)
        ->assertSee(\App\Domains\Patients\Presenters\PatientPresenter::fullName($patient))
        ->assertSee('Health Profile', false)
        ->assertSee(PatientsList::getUrl(panel: 'physio'), false)
        ->assertSee(PatientProfile::getUrl(['patient_id' => $encryptedPatientId], panel: 'physio'), false)
        ->assertDontSee('mh-breadcrumb', false);
});

it('returns expected breadcrumb items from patient profile page class', function (): void {
    $user = breadcrumbPhysioTherapist();
    $patient = breadcrumbPatient((int) $user->id);

    $this->actingAs($user);

    $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class);

    $items = $component->instance()->getPageBreadcrumbItems();

    expect($items)->toHaveCount(2)
        ->and($items[0]['label'])->toBe('Patients')
        ->and($items[0]['url'])->toBe(PatientsList::getUrl(panel: 'physio'))
        ->and($items[1]['label'])->toBe("Katherine O'Keefe")
        ->and($items[1]['url'])->toBeNull();
});
