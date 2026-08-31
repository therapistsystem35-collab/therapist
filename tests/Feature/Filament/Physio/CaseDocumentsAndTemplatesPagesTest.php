<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use Livewire\Livewire;

function caseDocsTemplatesTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('shows upload and assign shortcuts on an open case detail page', function (): void {
    $user = caseDocsTemplatesTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSee('Upload doc')
        ->assertSee('Assign template')
        ->assertSee('Templates')
        ->assertSee('Documents')
        ->assertSeeHtml('uploadDocModalOpen = true')
        ->assertSeeHtml('assignTemplateModalOpen = true')
        ->assertSeeHtml('uploadDocSuccessModalOpen')
        ->assertSeeHtml('assignTemplateSuccessModalOpen')
        ->assertSeeHtml('assignTemplateSuccessContext')
        ->assertSeeHtml('scroll-to-session-templates')
        ->assertSeeHtml('scroll-to-case-templates')
        ->assertSee('No thank you')
        ->assertSee('View it now')
        ->assertSee('Assessment templates')
        ->assertDontSee('Files attached to this case')
        ->call('openDocumentUpload')
        ->assertSet('showDocumentUpload', true)
        ->call('cancelDocumentUpload')
        ->assertSet('showDocumentUpload', false)
        ->call('openAssignTemplateModal');
});

it('dispatches a success follow-up event after assigning a template from case detail', function (): void {
    $user = caseDocsTemplatesTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    $template = \App\Domains\Templates\Models\Template::query()->create([
        'user_id' => $user->id,
        'name' => 'ROM checklist',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('openAssignTemplateModal')
        ->set('assignPickerTemplateId', $template->id)
        ->call('assignSelectedTemplate')
        ->assertDispatched('close-assign-template-modal')
        ->assertDispatched('assign-template-succeeded', context: 'case');
});

it('opens the upload panel when visiting documents with action=upload', function (): void {
    $user = caseDocsTemplatesTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
        'action' => 'upload',
    ])
        ->test(PatientCaseDocuments::class)
        ->assertSuccessful()
        ->assertSet('showDocumentUpload', true)
        ->assertSet('autoOpenUpload', true)
        ->call('cancelDocumentUpload')
        ->assertSet('showDocumentUpload', false);
});

it('shows the assessment templates column and can open the assign modal', function (): void {
    $user = caseDocsTemplatesTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSee('Assessment templates')
        ->assertSee('No templates assigned yet.')
        ->assertSee('Assign template')
        ->call('openAssignTemplateModal');
});

it('opens the assign template modal when visiting case detail with action=assign', function (): void {
    $user = caseDocsTemplatesTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
        'action' => 'assign',
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSet('autoOpenAssign', true);
});
