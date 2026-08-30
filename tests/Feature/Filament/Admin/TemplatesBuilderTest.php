<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;
use App\Filament\Admin\Pages\Templates;
use App\Filament\Physio\Patients\Pages\PatientCaseTemplates;
use Livewire\Livewire;

/**
 * @return array<int, array{label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}>
 */
function adminFieldRow(array $overrides = []): array
{
    return array_merge([
        'label' => 'Field label',
        'type' => 'text',
        'required' => false,
        'options' => [],
        'scale_min' => 0,
        'scale_max' => 10,
        'scale_step' => 1,
    ], $overrides);
}

it('does not render the removed patient template level option in the admin builder', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->assertDontSee('Template Level')
        ->assertDontSeeHtml('value="patient"');
});

it('creates an admin-owned system template with fields of every supported type', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Full field coverage')
        ->set('createData.desc', 'Covers all nine field types.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Short text', 'type' => 'text']),
            adminFieldRow(['label' => 'Pain count', 'type' => 'number']),
            adminFieldRow(['label' => 'Notes', 'type' => 'textarea']),
            adminFieldRow(['label' => 'Choose one', 'type' => 'select', 'options' => ['Low', 'High']]),
            adminFieldRow(['label' => 'Red flags present', 'type' => 'boolean']),
            adminFieldRow(['label' => 'Seen on', 'type' => 'date']),
            adminFieldRow(['label' => 'Symptoms', 'type' => 'multiselect', 'options' => ['Swelling', 'Stiffness']]),
            adminFieldRow(['label' => 'Pain today', 'type' => 'scale', 'scale_min' => 0, 'scale_max' => 5, 'scale_step' => 1]),
            adminFieldRow(['label' => 'Range of motion', 'type' => 'section', 'required' => true]),
        ])
        ->call('createTemplate')
        ->assertNotified();

    $template = Template::query()->where('name', NameCasing::format('Full field coverage'))->firstOrFail();
    $fields = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();

    expect($fields)->toHaveCount(9)
        ->and($fields[0]->type)->toBe('text')
        ->and($fields[1]->type)->toBe('number')
        ->and($fields[2]->type)->toBe('textarea')
        ->and($fields[3]->type)->toBe('select')
        ->and($fields[3]->option_json)->toBe(['options' => ['Low', 'High']])
        ->and($fields[4]->type)->toBe('boolean')
        ->and($fields[5]->type)->toBe('date')
        ->and($fields[6]->type)->toBe('multiselect')
        ->and($fields[6]->option_json)->toBe(['options' => ['Swelling', 'Stiffness']])
        ->and($fields[7]->type)->toBe('scale')
        ->and($fields[7]->option_json)->toBe(['min' => 0, 'max' => 5, 'step' => 1])
        ->and($fields[8]->type)->toBe('section')
        ->and($fields[8]->required)->toBeFalse();
});

it('creates a therapist-owned custom template with fields', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'therapist')
        ->set('createData.therapist_user_id', (string) $therapist->id)
        ->set('createData.name', 'Therapist custom with fields')
        ->set('createData.desc', 'Private to therapist, has fields.')
        ->set('createData.type', 'custom')
        ->set('createData.applies_to_case', false)
        ->set('createData.applies_to_session', true)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Session note', 'type' => 'textarea']),
            adminFieldRow(['label' => 'Difficulty', 'type' => 'select', 'options' => ['Easy', 'Hard']]),
        ])
        ->call('createTemplate')
        ->assertNotified();

    $template = Template::query()->where('name', NameCasing::format('Therapist custom with fields'))->firstOrFail();

    expect($template->user_id)->toBe($therapist->id)
        ->and($template->is_default)->toBeFalse()
        ->and(TemplateField::query()->where('template_id', $template->id)->count())->toBe(2);
});

it('still creates a metadata-only template with zero fields when none are added', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'No fields template')
        ->set('createData.desc', 'Metadata only, unchanged behavior.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->call('createTemplate')
        ->assertNotified();

    $template = Template::query()->where('name', NameCasing::format('No fields template'))->firstOrFail();

    expect(TemplateField::query()->where('template_id', $template->id)->count())->toBe(0);
});

it('rejects creating a template when neither case nor session is selected', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'No context template')
        ->set('createData.desc', 'Should fail context validation.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', false)
        ->set('createData.applies_to_session', false)
        ->call('createTemplate')
        ->assertHasErrors(['createData.applies_to_case']);

    expect(Template::query()->where('name', 'No context template')->exists())->toBeFalse();
});

it('rejects an invalid field type during Admin create validation', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Invalid type template')
        ->set('createData.desc', 'Should fail normalization.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Broken', 'type' => 'checkbox']),
        ])
        ->call('createTemplate')
        ->assertHasErrors(['newTemplate_fields.0.type']);

    expect(Template::query()->where('name', 'Invalid type template')->exists())->toBeFalse();
});

it('rejects a select field without options through domain normalization', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Missing select options')
        ->set('createData.desc', 'Should fail normalization.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Response', 'type' => 'select', 'options' => []]),
        ])
        ->call('createTemplate')
        ->assertHasErrors(['newTemplate_fields.0.options']);

    expect(Template::query()->where('name', 'Missing select options')->exists())->toBeFalse();
});

it('rejects a multiselect field without options through domain normalization', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Missing multiselect options')
        ->set('createData.desc', 'Should fail normalization.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Symptoms', 'type' => 'multiselect', 'options' => []]),
        ])
        ->call('createTemplate')
        ->assertHasErrors(['newTemplate_fields.0.options']);

    expect(Template::query()->where('name', 'Missing multiselect options')->exists())->toBeFalse();
});

it('rejects missing field labels through domain normalization', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Missing label template')
        ->set('createData.desc', 'Should fail normalization.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => '   ', 'type' => 'text']),
        ])
        ->call('createTemplate')
        ->assertHasErrors(['newTemplate_fields.0.label']);

    expect(Template::query()->where('name', 'Missing label template')->exists())->toBeFalse();
});

it('rejects a grid field type through domain normalization since it is seed-defined only', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Grid rejection template')
        ->set('createData.desc', 'Should fail normalization.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Should not be creatable', 'type' => 'grid']),
        ])
        ->call('createTemplate')
        ->assertHasErrors(['newTemplate_fields.0.type']);

    expect(Template::query()->where('name', 'Grid rejection template')->exists())->toBeFalse();
});

it('never renders grid as a selectable field type option in the admin create modal', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->assertDontSeeHtml('data-toolbox-type="grid"')
        ->assertSee('template-survey-designer-canvas', false);
});

it('round trips fields from an admin-created system template through case assignment and fill', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = makeTherapistProfile();
    $therapistUser = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    // Admin builds a system template with real fields via the Task 6 create flow.
    Livewire::actingAs($admin)
        ->test(Templates::class)
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'Admin case intake')
        ->set('createData.desc', 'Built by admin, assigned by a therapist.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->set('createData.fields', [
            adminFieldRow(['label' => 'Pain level', 'type' => 'number', 'required' => true]),
            adminFieldRow(['label' => 'Symptoms', 'type' => 'multiselect', 'required' => true, 'options' => ['Swelling', 'Stiffness']]),
        ])
        ->call('createTemplate')
        ->assertNotified();

    $template = Template::query()->where('name', NameCasing::format('Admin case intake'))->firstOrFail();

    expect($template->type->value)->toBe('system')
        ->and(TemplateField::query()->where('template_id', $template->id)->count())->toBe(2);

    $numberField = TemplateField::query()->where('template_id', $template->id)->where('type', 'number')->firstOrFail();
    $multiField = TemplateField::query()->where('template_id', $template->id)->where('type', 'multiselect')->firstOrFail();

    // A therapist (who did not create the template) assigns the system template to a case, then fills it in.
    $component = Livewire::actingAs($therapistUser)->withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseTemplates::class);

    $component->set('assignPickerTemplateId', $template->id)
        ->call('assignSelectedTemplate');

    $entry = FormEntry::query()->where('injury_id', $case->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->call('persistFillAnswer', (int) $numberField->id, '7')
        ->call('persistFillAnswer', (int) $multiField->id, '["Swelling"]');

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->where('template_field_id', $numberField->id)->value('value'))
        ->toBe('7')
        ->and(FormAnswer::query()->where('form_entry_id', $entry->id)->where('template_field_id', $multiField->id)->value('value'))
        ->toBe('["Swelling"]')
        ->and($entry->fresh()->filled_at)->not->toBeNull();
});
