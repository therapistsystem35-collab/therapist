<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateManagementHold;
use Livewire\Livewire;

beforeEach(function (): void {
    if (TemplateManagementHold::active()) {
        test()->markTestSkipped('Physio template management is temporarily unavailable.');
    }
});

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

it('creates a custom template with normalized field definitions from the consolidated builder page', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->assertSee('Back to templates', false)
        ->assertSeeHtml('template-builder-back')
        ->assertSeeHtml('templateBuilderDraft')
        ->assertSeeHtml('tpl-forms-canvas')
        ->assertSeeHtml('aside class="tpl-forms-fab"')
        ->assertSeeHtml('title="Add section"')
        ->assertSee('Save draft')
        ->assertSee('Publish')
        ->assertSee('Cancel')
        ->assertSeeHtml(\App\Filament\Physio\Pages\TemplatesList::getUrl(panel: 'physio'))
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
        ->assertHasNoErrors()
        ->assertNoRedirect();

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

it('stays on the builder after create and switches into edit mode for the saved template', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $component = Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Stay put checklist')
        ->set('newTemplate_fields', [
            [
                'id' => null,
                'label' => 'Pain',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->call('saveTemplate')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertNotSet('templateId', null);

    $template = Template::query()->where('name', 'Stay Put Checklist')->firstOrFail();

    expect($component->get('templateId'))->toBe((int) $template->id)
        ->and($component->get('newTemplate_fields.0.id'))->toBe((int) $template->fields()->firstOrFail()->id);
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
        ->call('saveTemplate', null, 'published')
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
        ->call('saveTemplate', null, 'published')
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
        ->call('saveTemplate', null, 'published')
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

it('persists a client-side question removal when saving from the Alpine draft payload', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'remove then save')
        ->call('saveTemplate', [
            [
                'id' => null,
                'uid' => 'second-uid',
                'label' => 'Second question',
                'type' => TemplateFieldType::Text->value,
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->assertHasNoErrors()
        ->assertCount('newTemplate_fields', 1)
        ->assertSet('newTemplate_fields.0.label', 'Second question');

    $template = Template::query()->where('name', 'Remove Then Save')->firstOrFail();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields)->toHaveCount(1)
        ->and($fields[0]->label)->toBe('Second question');
});

it('persists a drag-reordered question order after saving', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'reordered template')
        ->call('saveTemplate', [
            ['id' => null, 'uid' => 'second-uid', 'label' => 'Second', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['id' => null, 'uid' => 'first-uid', 'label' => 'First', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
        ])
        ->assertHasNoErrors();

    $template = Template::query()->where('name', 'Reordered Template')->firstOrFail();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields[0]->label)->toBe('Second')
        ->and($fields[1]->label)->toBe('First');
});

it('saves a client-reordered field-key payload in the submitted order', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'sortable keys template')
        ->call('saveTemplate', [
            ['id' => null, 'uid' => 'third-uid', 'label' => 'Third', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['id' => null, 'uid' => 'first-uid', 'label' => 'First', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['id' => null, 'uid' => 'second-uid', 'label' => 'Second', 'type' => TemplateFieldType::Text->value, 'required' => false, 'options' => [], 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
        ])
        ->assertHasNoErrors()
        ->assertSet('newTemplate_fields.0.label', 'Third')
        ->assertSet('newTemplate_fields.1.label', 'First')
        ->assertSet('newTemplate_fields.2.label', 'Second');
});

it('refuses to delete an answered question and leaves the unanswered question in place when the save drops both', function (): void {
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
        ->call('saveTemplate', null, 'published')
        ->assertHasErrors('newTemplate_fields');

    expect($answeredField->fresh()->archived_at)->toBeNull()
        ->and(FormAnswer::query()->where('template_field_id', $answeredField->id)->count())->toBe($answerCount)
        ->and(TemplateField::query()->where('id', $openField->id)->exists())->toBeTrue()
        ->and(TemplateField::query()->where('template_id', $template->id)->where('label', 'Replacement question')->exists())->toBeFalse();
});

it('deactivates an answered question and hard-deletes an unanswered question on save', function (): void {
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

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->set('newTemplate_fields', [
            [
                'id' => $answeredField->id,
                'label' => 'Old answered field',
                'type' => TemplateFieldType::Text->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
                'archived' => true,
            ],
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
        ->call('saveTemplate', null, 'published')
        ->assertHasNoErrors();

    expect($answeredField->fresh()->archived_at)->not->toBeNull()
        ->and(FormAnswer::query()->where('template_field_id', $answeredField->id)->exists())->toBeTrue()
        ->and(TemplateField::query()->where('id', $openField->id)->exists())->toBeFalse()
        ->and(TemplateField::query()->where('template_id', $template->id)->active()->pluck('label')->all())
        ->toBe(['Replacement question']);
});

it('opens an in-page survey preview from a valid draft without redirecting', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $component = Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Preview checklist')
        ->set('newTemplate_fields', [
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
        ])
        ->call('previewTemplate')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertDispatched('open-template-survey-preview');

    $schema = $component->get('previewSurveyJson');

    expect($schema['pages'][0]['elements'][0]['name'])->toBe('field_0')
        ->and($schema['pages'][0]['elements'][0]['type'])->toBe('rating')
        ->and($component->get('previewNormalizedFields'))->toHaveCount(1);
});

it('does not persist form answers when preview complete is valid', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $answersBefore = FormAnswer::query()->count();
    $entriesBefore = FormEntry::query()->count();

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Preview checklist')
        ->set('newTemplate_fields', [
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
        ])
        ->call('previewTemplate')
        ->call('completePreviewFill', ['field_0' => 4])
        ->assertHasNoErrors()
        ->assertDispatched('close-template-survey-preview')
        ->assertNotified('Preview looks valid.');

    expect(FormAnswer::query()->count())->toBe($answersBefore)
        ->and(FormEntry::query()->count())->toBe($entriesBefore);
});

it('persists a duplicated question when saving the Alpine draft payload', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'duplicate checklist')
        ->call('saveTemplate', [
            [
                'id' => null,
                'uid' => 'abc123',
                'label' => 'Pain today',
                'type' => TemplateFieldType::Text->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            [
                'id' => null,
                'uid' => 'abc123-copy',
                'label' => 'Pain today (copy)',
                'type' => TemplateFieldType::Text->value,
                'required' => true,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
        ])
        ->assertHasNoErrors()
        ->assertCount('newTemplate_fields', 2)
        ->assertSet('newTemplate_fields.0.label', 'Pain today')
        ->assertSet('newTemplate_fields.1.label', 'Pain today (copy)')
        ->assertSet('newTemplate_fields.1.required', true);

    $template = Template::query()->where('name', 'Duplicate Checklist')->firstOrFail();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields)->toHaveCount(2)
        ->and($fields[1]->label)->toBe('Pain today (copy)')
        ->and($fields[1]->required)->toBeTrue();
});

it('returns validation errors from saveTemplate without persisting', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $component = Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Invalid type template');

    $result = $component->instance()->saveTemplate([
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
    ]);

    expect($result['ok'])->toBeFalse()
        ->and($result['errors'])->toHaveKey('newTemplate_fields.0.type');

    expect(Template::query()->where('name', 'Invalid type template')->exists())->toBeFalse();
});

it('previews from a client draft payload without redirecting', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $component = Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Preview checklist')
        ->call('previewTemplateFromClient', [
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
        ])
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertDispatched('open-template-survey-preview');

    expect($component->get('previewNormalizedFields'))->toHaveCount(1)
        ->and($component->get('newTemplate_fields.0.label'))->toBe('Pain today');
});
