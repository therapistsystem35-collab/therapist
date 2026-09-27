<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;
use Tests\Browser\Support\DomClick;

/**
 * Latest B1 deferred medical-history tabs: chronic mounts on load; allergy waits for click.
 */
test('physio medical history loads chronic and mounts allergy tab on first open', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-mh@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eMh',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(PatientMedicalHistory::getUrl([
        'patient_id' => EncryptedId::encode((int) $patient->id),
    ], panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Chronic Conditions')
        ->assertSee('No chronic conditions yet')
        ->assertSee('Allergies');

    DomClick::text($page, 'Allergies');
    $page->assertSee('No allergies yet');
})->group('e2e', 'e2e-phase-4');
