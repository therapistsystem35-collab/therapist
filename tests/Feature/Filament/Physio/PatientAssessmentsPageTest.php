<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientAssessments;
use Livewire\Livewire;

function assessmentsPhysioTherapistUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

it('allows the owning therapist to view their patient form entry', function (): void {
    $therapist = assessmentsPhysioTherapistUser();
    $patient = makePatient((int) $therapist->id);
    $template = Template::query()->create([
        'therapist_id' => $therapist->id,
        'name' => 'Assessment',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => null,
        'session_id' => null,
        'therapist_id' => $therapist->id,
        'filled_at' => now(),
    ]);

    $this->actingAs($therapist);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientAssessments::class)
        ->call('viewEntry', (int) $entry->id)
        ->assertSet('viewingEntry.id', $entry->id);
});

it('forbids viewing a form entry that belongs to another therapist patient', function (): void {
    $owner = assessmentsPhysioTherapistUser();
    $intruder = assessmentsPhysioTherapistUser();
    $ownerPatient = makePatient((int) $owner->id);
    $intruderPatient = makePatient((int) $intruder->id);

    $template = Template::query()->create([
        'therapist_id' => $owner->id,
        'name' => 'Clinical notes',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);
    $foreignEntry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $ownerPatient->user_id,
        'injury_id' => null,
        'session_id' => null,
        'therapist_id' => $owner->id,
        'filled_at' => now(),
    ]);

    $this->actingAs($intruder);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $intruderPatient->id)])
        ->test(PatientAssessments::class)
        ->call('viewEntry', (int) $foreignEntry->id)
        ->assertForbidden();
});
