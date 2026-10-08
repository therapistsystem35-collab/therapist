<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Livewire\Livewire;

function caseFillTemplate(int $therapistUserId, string $level = 'case', bool $isActive = true): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => ucfirst($level).' template '.fake()->unique()->word(),
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => $level === 'case',
        'applies_to_session' => $level === 'session',
        'is_default' => false,
        'is_active' => $isActive,
    ]);
}

function caseFillLivewire(Injury $case, $patient, User $user)
{
    return Livewire::actingAs($user)->withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);
}

it('assigns fills and reloads a case template entry', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain level',
        'field_key' => 'pain_level',
        'type' => 'number',
        'required' => true,
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)
        ->call('assignSelectedTemplate')
        ->assertSet('assignPickerTemplateId', null);

    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->set('fillAnswers.'.$field->id, '7')
        ->assertSet('fillIsDirty', true)
        ->call('saveFillTemplateAnswers')
        ->assertSet('fillIsDirty', false)
        ->call('openFillTemplateModal', (int) $entry->id);

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('7')
        ->and($entry->fresh()->filled_at)->not->toBeNull();

    $component->assertSeeHtml('tpl-fillout-delete')
        ->assertSee('Delete response')
        ->call('deleteFillAnswer', (int) $field->id);

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->exists())->toBeFalse()
        ->and($component->html())->not->toContain('tpl-fillout-delete');
});

it('keeps the first saved answer when the same field is saved again', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Note',
        'field_key' => 'note',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, 'first')
        ->call('persistFillAnswer', (int) $field->id, 'second');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('first')
        ->and($component->get('fillFieldErrors')[(int) $field->id])->toBe('This question already has an answer.');
});

it('shows an inline field error without blocking sibling field saves', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $numberField = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Score',
        'field_key' => 'score',
        'type' => 'number',
        'required' => false,
        'order_indx' => 1,
    ]);
    $textField = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Comment',
        'field_key' => 'comment',
        'type' => 'text',
        'required' => false,
        'order_indx' => 2,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();
    $component->call('openFillTemplateModal', (int) $entry->id);

    $component->call('persistFillAnswer', (int) $textField->id, 'Saved comment')
        ->call('persistFillAnswer', (int) $numberField->id, 'bad');

    expect($component->get('fillFieldErrors')[(int) $numberField->id] ?? null)
        ->toContain('must be a number')
        ->and(FormAnswer::query()->where('form_entry_id', $entry->id)->where('template_field_id', $textField->id)->value('value'))
        ->toBe('Saved comment');
});

it('creates two independently fillable entries when assigning the same template twice', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');

    expect(FormEntry::query()->where('injury_id', $case->id)->count())->toBe(2);
});

it('only offers case-level templates in the assign picker', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $caseTemplate = caseFillTemplate((int) $therapist->user_id, 'case');
    $sessionTemplate = caseFillTemplate((int) $therapist->user_id, 'session');

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->call('openAssignTemplateModal');

    $pickerIds = $component->get('assignPickerTemplateIds');

    expect($pickerIds)->toContain((int) $caseTemplate->id)
        ->not->toContain((int) $sessionTemplate->id);

    $component->assertSee('Search templates by name');
});

it('does not render archived fields in the fill modal', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $activeField = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Visible',
        'field_key' => 'visible',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);
    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Hidden archived',
        'field_key' => 'hidden',
        'type' => 'text',
        'required' => false,
        'order_indx' => 2,
        'archived_at' => now(),
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->assertSee('Visible')
        ->assertDontSee('Hidden archived');

    $kept = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Kept answer',
        'field_key' => 'kept_answer',
        'type' => 'text',
        'required' => false,
        'order_indx' => 3,
    ]);
    app(FormEntryService::class)->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $kept->id,
        value: 'Still here',
        therapistUserId: (int) $therapist->user_id,
    ));
    $kept->update(['archived_at' => now()]);

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->assertSee('Kept answer')
        ->assertDontSee('Hidden archived');

    expect($component->html())->toMatch('/id="tpl-field-'.$kept->id.'"[^>]*disabled/');

    expect(array_keys($component->get('fillAnswers')))->toBe([(int) $activeField->id, (int) $kept->id])
        ->and($component->get('fillAnswers')[(int) $kept->id])->toBe('Still here');
});

it('blocks assign and fill mutations on a closed case', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->call('openAssignTemplateModal')
        ->set('assignPickerTemplateId', $template->id)
        ->call('assignSelectedTemplate')
        ->assertNotified();

    expect(FormEntry::query()->where('injury_id', $case->id)->count())->toBe(0);
});

it('notifies the therapist when template assignment fails instead of surfacing a livewire error', function (): void {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();
    $patient = makePatient((int) $intruder->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $intruder->user_id,
    ]);
    $foreignTemplate = caseFillTemplate((int) $owner->user_id);

    caseFillLivewire($case, $patient, User::query()->findOrFail($intruder->user_id))
        ->set('assignPickerTemplateId', $foreignTemplate->id)
        ->call('assignSelectedTemplate')
        ->assertNotified('Template not found.')
        ->assertSet('assignPickerTemplateId', $foreignTemplate->id);

    expect(FormEntry::query()->where('injury_id', $case->id)->count())->toBe(0);
});

it('persists a yes or no boolean field through the fill modal', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Red flags present',
        'field_key' => 'red_flags',
        'type' => 'boolean',
        'required' => true,
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, '1');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('1');
});

it('round-trips multiselect values as json in form answers', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Symptoms',
        'field_key' => 'symptoms',
        'type' => 'multiselect',
        'required' => true,
        'option_json' => ['options' => ['Swelling', 'Stiffness', 'Weakness']],
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, '["Swelling","Weakness"]');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))
        ->toBe('["Swelling","Weakness"]');
});

it('enforces scale bounds during fill saves', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain today',
        'field_key' => 'pain_today',
        'type' => 'scale',
        'required' => true,
        'option_json' => ['min' => 0, 'max' => 5, 'step' => 1],
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, '7');

    expect($component->get('fillFieldErrors')[(int) $field->id] ?? '')
        ->toContain('between 0 and 5');

    $component->call('persistFillAnswer', (int) $field->id, '4');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))
        ->toBe('4');
});

it('renders section headers without creating form answers', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $section = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain Assessment',
        'field_key' => 'pain_assessment',
        'type' => 'section',
        'required' => false,
        'order_indx' => 1,
    ]);
    $textField = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Notes',
        'field_key' => 'notes',
        'type' => 'text',
        'required' => false,
        'order_indx' => 2,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->assertSee('Pain Assessment')
        ->call('persistFillAnswer', (int) $textField->id, 'Saved note');

    expect(array_keys($component->get('fillAnswers')))->toBe([(int) $textField->id])
        ->and(FormAnswer::query()->where('form_entry_id', $entry->id)->count())->toBe(1)
        ->and(FormAnswer::query()->where('template_field_id', $section->id)->exists())->toBeFalse();
});

it('opens filled entries in preview mode without persisting edits', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain level',
        'field_key' => 'pain_level',
        'type' => 'scale',
        'required' => true,
        'option_json' => ['min' => 0, 'max' => 10, 'step' => 1],
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, '8')
        ->call('openViewTemplateModal', (int) $entry->id)
        ->assertSet('fillModalMode', 'fill')
        ->assertSee('Pain level')
        ->assertDontSeeHtml('x-on:click="saveFill()"')
        ->assertSee('Close');

    $component->set('fillAnswers.'.$field->id, '3')
        ->assertSet('fillIsDirty', true)
        ->assertSeeHtml('x-on:click="saveFill()"');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('8');

    $component->call('saveFillTemplateAnswers')
        ->assertSet('fillIsDirty', false)
        ->assertDontSeeHtml('x-on:click="saveFill()"');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('8');
});

/**
 * @return array{rows: array<int, array{key: string, label: string}>, columns: array<int, array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string}}
 */
function caseFillGridOptionJson(): array
{
    return [
        'rows' => [
            ['key' => 'neck', 'label' => 'Neck'],
            ['key' => 'shoulder', 'label' => 'Shoulder'],
        ],
        'columns' => [
            ['key' => 'left', 'label' => 'Left'],
            ['key' => 'right', 'label' => 'Right'],
        ],
        'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
    ];
}

it('renders grid row and column labels in the fill modal for a rom style field', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => caseFillGridOptionJson(),
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->assertSee('Neck')
        ->assertSee('Shoulder')
        ->assertSee('Left')
        ->assertSee('Right')
        ->assertSeeHtml('tpl-fillout-grid-table');
});

it('round-trips grid values as nested json in form answers', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => caseFillGridOptionJson(),
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $gridValue = json_encode(['neck' => ['left' => '90', 'right' => '85']], JSON_THROW_ON_ERROR);

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, $gridValue);

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))
        ->toBe($gridValue);
});

it('rejects grid values outside configured bounds during fill saves', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => caseFillGridOptionJson(),
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, json_encode(['neck' => ['left' => '400']], JSON_THROW_ON_ERROR));

    expect($component->get('fillFieldErrors')[(int) $field->id] ?? '')
        ->toContain('between 0 and 360');
});

it('rejects an unknown grid row key during fill saves', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => caseFillGridOptionJson(),
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $field->id, json_encode(['not_a_joint' => ['left' => '90']], JSON_THROW_ON_ERROR));

    expect($component->get('fillFieldErrors')[(int) $field->id] ?? '')
        ->toContain('unknown row');
});

it('persists grid values typed cell-by-cell through the real wire:model binding without requiring every cell', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => caseFillGridOptionJson(),
        'order_indx' => 1,
    ]);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    // Each grid input is bound to its own leaf path (fillAnswers.{id}.{row}.{col}),
    // so Livewire's updated() hook fires per-cell — not with the whole grid —
    // unlike persistFillAnswer() called directly with a pre-built JSON string.
    $component->call('openFillTemplateModal', (int) $entry->id)
        ->set('fillAnswers.'.$field->id.'.neck.left', '90')
        ->assertHasNoErrors()
        ->set('fillAnswers.'.$field->id.'.shoulder.left', '170')
        ->assertSet('fillIsDirty', true)
        ->call('saveFillTemplateAnswers')
        ->assertSet('fillIsDirty', false);

    expect($component->get('fillFieldErrors')[(int) $field->id] ?? null)->toBeNull();

    $stored = FormAnswer::query()->where('form_entry_id', $entry->id)->where('template_field_id', $field->id)->value('value');

    expect(json_decode((string) $stored, true))->toBe([
        'neck' => ['left' => '90'],
        'shoulder' => ['left' => '170'],
    ]);
});

it('deletes a case template assignment and its answers without deleting the template', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = caseFillTemplate((int) $therapist->user_id);

    $component = caseFillLivewire($case, $patient, User::query()->findOrFail($therapist->user_id));
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('confirmRemoveAssignedTemplate', (int) $entry->id)
        ->assertSet('removeAssignedTemplateEntryId', (int) $entry->id)
        ->call('removeAssignedTemplate')
        ->assertSet('removeAssignedTemplateEntryId', null);

    expect(FormEntry::query()->whereKey($entry->id)->exists())->toBeFalse()
        ->and(Template::query()->whereKey($template->id)->exists())->toBeTrue()
        ->and(FormEntry::query()->where('injury_id', $case->id)->count())->toBe(0);
});
