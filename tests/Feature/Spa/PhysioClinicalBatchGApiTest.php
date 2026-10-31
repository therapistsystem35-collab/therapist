<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function clinicalPhysioFixture(): array
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->id,
        'status' => 'active',
        'title' => 'Clinical knee case',
    ]);

    return compact('therapist', 'patient', 'case');
}

it('requires authentication for batch G clinical endpoints', function (): void {
    $this->getJson('/api/physio/patients/x/medical-history')->assertUnauthorized();
    $this->getJson('/api/physio/patients/x/cases/y/pain-map')->assertUnauthorized();
    $this->getJson('/api/physio/form-entries/x')->assertUnauthorized();
});

it('loads and mutates medical history for an owned patient', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = clinicalPhysioFixture();
    $patientEnc = EncryptedId::encode((int) $patient->id);

    MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'Asthma',
    ]);

    $this->actingAs($therapist)
        ->getJson("/api/physio/patients/{$patientEnc}/medical-history")
        ->assertOk()
        ->assertJsonPath('data.counts.chronic', 1)
        ->assertJsonFragment(['name' => 'Asthma']);

    $created = $this->actingAs($therapist)
        ->postJson("/api/physio/patients/{$patientEnc}/medical-history/allergy", [
            'name' => 'Penicillin',
            'since' => '2020-01-01',
            'notes' => 'Rash',
        ])
        ->assertCreated()
        ->json('data');

    expect($created['name'])->toBe('Penicillin');

    $recordEnc = $created['id'];

    $this->actingAs($therapist)
        ->patchJson("/api/physio/patients/{$patientEnc}/medical-history/allergy/{$recordEnc}", [
            'name' => 'Penicillin G',
            'since' => '2020-01-01',
            'notes' => 'Mild rash',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Penicillin G');

    $this->actingAs($therapist)
        ->patchJson("/api/physio/patients/{$patientEnc}/medical-history/sleep-pattern", [
            'sleep_pattern' => 'Wakes twice nightly',
        ])
        ->assertOk()
        ->assertJsonPath('data.sleep_pattern', 'Wakes twice nightly');

    $this->actingAs($therapist)
        ->deleteJson("/api/physio/patients/{$patientEnc}/medical-history/allergy/{$recordEnc}")
        ->assertNoContent();
});

it('hides foreign patient medical history from other therapists', function (): void {
    ['therapist' => $owner, 'patient' => $patient] = clinicalPhysioFixture();
    ['therapist' => $intruder] = clinicalPhysioFixture();
    $patientEnc = EncryptedId::encode((int) $patient->id);

    $this->actingAs($intruder)
        ->getJson("/api/physio/patients/{$patientEnc}/medical-history")
        ->assertNotFound();

    expect($owner->id)->not->toBe($intruder->id);
});

it('loads and replaces pain map points for an owned case', function (): void {
    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case] = clinicalPhysioFixture();
    $patientEnc = EncryptedId::encode((int) $patient->id);
    $caseEnc = EncryptedId::encode((int) $case->id);

    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.2,
        'y' => 0.3,
        'severity' => 'mild',
    ]);

    $this->actingAs($therapist)
        ->getJson("/api/physio/patients/{$patientEnc}/cases/{$caseEnc}/pain-map")
        ->assertOk()
        ->assertJsonPath('data.readonly', false)
        ->assertJsonCount(1, 'data.points');

    $this->actingAs($therapist)
        ->putJson("/api/physio/patients/{$patientEnc}/cases/{$caseEnc}/pain-map", [
            'points' => [
                ['x' => 0.5, 'y' => 0.6, 'severity' => 'severe'],
                ['x' => 0.1, 'y' => 0.9, 'severity' => 'moderate'],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(2, 'data.points');

    expect(PainPoint::query()->where('injury_id', $case->id)->count())->toBe(2);
});

it('fills a case-assigned SurveyJS template entry via JSON API', function (): void {
    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case] = clinicalPhysioFixture();
    $patientEnc = EncryptedId::encode((int) $patient->id);
    $caseEnc = EncryptedId::encode((int) $case->id);

    $template = Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'SPA fill template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
        'status' => 'published',
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain level',
        'field_key' => 'pain_level',
        'type' => 'number',
        'required' => true,
        'order_indx' => 1,
    ]);

    $entry = app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->id,
    ));
    $entryEnc = EncryptedId::encode((int) $entry->id);

    $this->actingAs($therapist)
        ->getJson("/api/physio/patients/{$patientEnc}/cases/{$caseEnc}/templates")
        ->assertOk()
        ->assertJsonFragment(['name' => 'SPA fill template']);

    $show = $this->actingAs($therapist)
        ->getJson("/api/physio/form-entries/{$entryEnc}")
        ->assertOk()
        ->json('data');

    expect($show['name'])->toBe('SPA fill template')
        ->and($show['survey_schema'])->toBeArray()
        ->and($show['readonly'])->toBeFalse();

    $this->actingAs($therapist)
        ->putJson("/api/physio/form-entries/{$entryEnc}/answers", [
            'answers' => [
                'field_'.$field->id => '7',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.filled_at', fn ($value) => filled($value));

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('7');
});
