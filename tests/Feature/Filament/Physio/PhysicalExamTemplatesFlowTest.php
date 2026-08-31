<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Database\Seeders\PhysicalExamTemplateSeeder;
use Livewire\Livewire;

it('offers the seeded physical exam system templates in the case assign picker', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    $component = Livewire::actingAs(User::query()->findOrFail($therapist->user_id))->withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    $component->call('openAssignTemplateModal');

    $pickerNames = collect($component->get('assignPickerTemplates'))
        ->map(static fn ($template) => $template->name)
        ->all();

    expect($pickerNames)->toContain(PhysicalExamSystemTemplates::ROM_STRENGTH_NAME)
        ->and($pickerNames)->toContain(PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME)
        ->and($pickerNames)->toContain(PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME);
});

it('assigns fills and reloads the seeded ROM & Strength grid template on a case', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    $romTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::ROM_STRENGTH_NAME)->firstOrFail();
    $romField = TemplateField::query()
        ->where('template_id', $romTemplate->id)
        ->where('field_key', 'range_of_motion')
        ->firstOrFail();

    $component = Livewire::actingAs(User::query()->findOrFail($therapist->user_id))->withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    $component->set('assignPickerTemplateId', $romTemplate->id)->call('assignSelectedTemplate');

    $entry = FormEntry::query()->where('injury_id', $case->id)->where('template_id', $romTemplate->id)->sole();

    $gridValue = json_encode(['neck' => ['left' => '90', 'right' => '85']], JSON_THROW_ON_ERROR);

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->assertSeeHtml('rom-strength-fill')
        ->assertSee('R.O.M. — Range of Motion')
        ->assertSee('Muscle Strength — / 5')
        ->assertSee('Neck')
        ->assertSee('Left')
        ->assertSee('Right')
        ->call('persistFillAnswer', (int) $romField->id, $gridValue);

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->where('template_field_id', $romField->id)->value('value'))
        ->toBe($gridValue)
        ->and($entry->fresh()->filled_at)->not->toBeNull();

    // Reload: reopening the fill modal decodes the stored grid JSON back into
    // the same nested row/column structure the fill UI expects.
    $component->call('openFillTemplateModal', (int) $entry->id);

    expect($component->get('fillAnswers')[(int) $romField->id])
        ->toBe(['neck' => ['left' => '90', 'right' => '85']]);
});
