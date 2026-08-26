<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\EditTemplate;
use Livewire\Livewire;

function makeUsedTemplateForBuilderEdit(int $therapistUserId, int $patientUserId): Template
{
    $template = Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Used builder template',
        'desc' => 'Before metadata update',
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = $template->fields()->create([
        'label' => 'Old answered field',
        'field_key' => 'old_answered_field',
        'type' => TemplateFieldType::Text->value,
        'required' => true,
        'order_indx' => 1,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $therapistUserId,
        'patient_user_id' => $patientUserId,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => 'Saved answer',
    ]);

    return $template->fresh(['fields']);
}

it('does not render the removed patient template level option in the physio builder', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->assertDontSee('Template Level')
        ->assertDontSeeHtml('value="patient"');
});

it('creates a custom template with normalized field definitions from the consolidated builder page', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'follow-up checklist')
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'Range of Motion',
                'type' => TemplateFieldType::Section->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            [
                'id' => null,
                'label' => 'Pain today',
                'type' => TemplateFieldType::Scale->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            [
                'id' => null,
                'label' => 'Symptoms',
                'type' => TemplateFieldType::Multiselect->value,
                'required' => false,
                'options' => ['Swelling', 'Stiffness'],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasNoErrors();

    $template = Template::query()->where('name', 'Follow-Up Checklist')->firstOrFail();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields)->toHaveCount(3)
        ->and($fields[0]->type)->toBe('section')
        ->and($fields[0]->required)->toBeFalse()
        ->and($fields[1]->type)->toBe('scale')
        ->and($fields[1]->option_json)->toBe(['min' => 0, 'max' => 10, 'step' => 1])
        ->and($fields[2]->type)->toBe('multiselect')
        ->and($fields[2]->option_json)->toBe(['options' => ['Swelling', 'Stiffness']]);
});

it('updates an unused custom template from the consolidated builder page', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Editable template',
        'desc' => 'Before update',
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = $template->fields()->create([
        'label' => 'Old field',
        'field_key' => 'old_field',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'editable template updated')
        ->set('newTemplate_desc', 'After update')
        ->set('newTemplate_fields', [
            [
                'id' => $field->id,
                'label' => 'New primary field',
                'type' => TemplateFieldType::Text->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            [
                'id' => null,
                'label' => 'Second field',
                'type' => TemplateFieldType::Date->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasNoErrors();

    $template->refresh();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($template->name)->toBe('Editable Template Updated')
        ->and($template->desc)->toBe('After update')
        ->and($fields)->toHaveCount(2)
        ->and($fields[0]->label)->toBe('New primary field')
        ->and($fields[1]->label)->toBe('Second field');
});

it('allows metadata-only edits on a used custom template', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $template = makeUsedTemplateForBuilderEdit((int) $therapist->user_id, (int) $patient->user_id);
    $existingField = $template->fields->firstOrFail();

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSet('newTemplate_name', 'Used builder template')
        ->assertSet('newTemplate_desc', 'Before metadata update')
        ->call('fieldsAreLocked')
        ->assertReturned(true)
        ->set('newTemplate_name', 'used builder template updated')
        ->set('newTemplate_desc', 'After metadata update')
        ->call('saveTemplate')
        ->assertHasNoErrors();

    $template->refresh();

    expect($template->name)->toBe('Used Builder Template Updated')
        ->and($template->desc)->toBe('After metadata update')
        ->and(TemplateField::query()->where('template_id', $template->id)->count())->toBe(1)
        ->and($existingField->fresh()->label)->toBe('Old answered field');
});

it('rejects field mutation attempts on a used custom template', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $template = makeUsedTemplateForBuilderEdit((int) $therapist->user_id, (int) $patient->user_id);
    $field = $template->fields->firstOrFail();
    $answerCount = FormAnswer::query()->where('template_field_id', $field->id)->count();

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', [
            [
                'id' => $field->id,
                'label' => 'Mutated label',
                'type' => TemplateFieldType::Text->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasErrors(['newTemplate_fields']);

    expect($field->fresh()->label)->toBe('Old answered field')
        ->and(FormAnswer::query()->where('template_field_id', $field->id)->count())->toBe($answerCount)
        ->and(TemplateField::query()->where('template_id', $template->id)->count())->toBe(1);
});

it('rejects an invalid field type during consolidated builder save validation', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Invalid type template')
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'Broken',
                'type' => 'checkbox',
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasErrors(['newTemplate_fields.0.type']);
});

it('rejects select fields without options through consolidated builder normalization', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Missing options')
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'Response',
                'type' => TemplateFieldType::Select->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasErrors(['newTemplate_fields.0.options']);
});

it('rejects missing field labels through consolidated builder normalization', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Missing label')
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => '   ',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasErrors(['newTemplate_fields.0.label']);
});

it('rejects a grid field type during consolidated builder save validation since grid is seed-defined only', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Grid rejection template')
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'Should not be creatable',
                'type' => 'grid',
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasErrors(['newTemplate_fields.0.type']);

    expect(Template::query()->where('name', 'Grid rejection template')->exists())->toBeFalse();
});

it('never renders grid as a selectable field type option in the physio builder', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->call('addField')
        ->assertDontSeeHtml('value="grid"');
});

it('requires confirmation before a delete removes a question, and cancelling keeps it', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $fields = [
        [
            'id' => null,
            'label' => 'First question',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
        [
            'id' => null,
            'label' => 'Second question',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
    ];

    $component = Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', $fields);

    $component
        ->call('confirmRemoveField', 0)
        ->assertSet('showRemoveFieldModal', true)
        ->assertSet('pendingRemoveFieldIndex', 0)
        ->assertSee('First question')
        ->assertCount('newTemplate_fields', 2);

    $component
        ->call('closeRemoveFieldModal')
        ->assertSet('showRemoveFieldModal', false)
        ->assertSet('pendingRemoveFieldIndex', null)
        ->assertCount('newTemplate_fields', 2)
        ->assertSet('newTemplate_fields.0.label', 'First question');

    $component
        ->call('confirmRemoveField', 0)
        ->call('performRemoveField')
        ->assertSet('showRemoveFieldModal', false)
        ->assertSet('pendingRemoveFieldIndex', null)
        ->assertCount('newTemplate_fields', 1)
        ->assertSet('newTemplate_fields.0.label', 'Second question');
});

it('reorders fields in place via reorderField', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', [
            ['id' => null, 'label' => 'First', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['id' => null, 'label' => 'Second', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['id' => null, 'label' => 'Third', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
        ])
        ->call('reorderField', 0, 2)
        ->assertSet('newTemplate_fields.0.label', 'Second')
        ->assertSet('newTemplate_fields.1.label', 'Third')
        ->assertSet('newTemplate_fields.2.label', 'First');
});

it('persists a drag-reordered question order after saving', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'reordered template')
        ->set('newTemplate_fields', [
            ['id' => null, 'label' => 'First', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['id' => null, 'label' => 'Second', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
        ])
        ->call('reorderField', 0, 1)
        ->call('saveTemplate')
        ->assertHasNoErrors();

    $template = Template::query()->where('name', 'Reordered Template')->firstOrFail();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields[0]->label)->toBe('Second')
        ->and($fields[1]->label)->toBe('First');
});

it('shows a fallback locked message when the locking entry has no case usage to count', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $template = makeUsedTemplateForBuilderEdit((int) $therapist->user_id, (int) $patient->user_id);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSee('Existing filled patient entries reference some of these questions');
});

it('shows the real case usage count in the locked message for a template used on a case', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Case-locked template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = $template->fields()->create([
        'label' => 'Pain today',
        'field_key' => 'pain_today',
        'type' => TemplateFieldType::Text->value,
        'required' => true,
        'order_indx' => 1,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => 'Saved answer',
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSee('1 existing patient entry references some of these questions');
});

it('inserts a new question after the selected index from the inline add bar', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'First question',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            [
                'id' => null,
                'label' => 'Second question',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('addFieldAfter', 0)
        ->assertSet('newTemplate_fields.0.label', 'First question')
        ->assertSet('newTemplate_fields.1.label', '')
        ->assertSet('newTemplate_fields.2.label', 'Second question')
        ->assertCount('newTemplate_fields', 3);
});

it('adds a new question and reorders it ahead of an answered question on a template with existing answers', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $template = makeUsedTemplateForBuilderEdit((int) $therapist->user_id, (int) $patient->user_id);
    $answeredField = $template->fields->firstOrFail();

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', [
            [
                'id' => $answeredField->id,
                'label' => $answeredField->label,
                'type' => $answeredField->type,
                'required' => $answeredField->required,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            [
                'id' => null,
                'label' => 'New question',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('reorderField', 1, 0)
        ->call('saveTemplate')
        ->assertHasNoErrors();

    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields)->toHaveCount(2)
        ->and($fields[0]->label)->toBe('New question')
        ->and($fields[0]->id)->not->toBe($answeredField->id)
        ->and($fields[1]->id)->toBe($answeredField->id)
        ->and($fields[1]->label)->toBe('Old answered field');
});

it('archives an answered question but hard-deletes an unanswered question when both are removed from a template with existing answers', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $template = makeUsedTemplateForBuilderEdit((int) $therapist->user_id, (int) $patient->user_id);
    $answeredField = $template->fields->firstOrFail();

    $openField = $template->fields()->create([
        'label' => 'Never answered field',
        'field_key' => 'never_answered_field',
        'type' => TemplateFieldType::Text->value,
        'required' => false,
        'order_indx' => 2,
    ]);

    $answerCount = FormAnswer::query()->where('template_field_id', $answeredField->id)->count();

    // Submitting a form without either original field simulates deleting both
    // via the builder's Delete button; a replacement field keeps the
    // "at least one question" save rule satisfied.
    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'Replacement question',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasNoErrors();

    expect($answeredField->fresh()->archived_at)->not->toBeNull()
        ->and(FormAnswer::query()->where('template_field_id', $answeredField->id)->count())->toBe($answerCount)
        ->and(TemplateField::query()->where('id', $openField->id)->exists())->toBeFalse()
        ->and(TemplateField::query()->where('template_id', $template->id)->active()->pluck('label')->all())
        ->toBe(['Replacement question']);
});

it('keeps add/delete/reorder controls available on a template with answers, flagging only the answered question as content-locked', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $template = makeUsedTemplateForBuilderEdit((int) $therapist->user_id, (int) $patient->user_id);

    $template->fields()->create([
        'label' => 'Open question',
        'field_key' => 'open_question',
        'type' => TemplateFieldType::Text->value,
        'required' => false,
        'order_indx' => 2,
    ]);

    $html = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->html();

    expect($html)->toContain('wire:click="addField"')
        ->and(substr_count($html, 'draggable="true"'))->toBe(2)
        ->and($html)->toContain('confirmRemoveField(0)')
        ->and($html)->toContain('confirmRemoveField(1)')
        ->and(substr_count($html, 'question-type-badge--locked'))->toBe(1);
});
