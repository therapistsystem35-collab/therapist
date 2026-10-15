<?php

declare(strict_types=1);

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateManagementHold;
use Livewire\Livewire;

beforeEach(function (): void {
    if (TemplateManagementHold::active()) {
        test()->markTestSkipped('Physio template management is temporarily unavailable.');
    }
});

it('saves a builder template as a draft and publishes it from the same page', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $component = Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Clinic intake')
        ->set('newTemplate_fields', [[
            'id' => null,
            'label' => 'Pain',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ]])
        ->call('saveTemplate')
        ->assertHasNoErrors()
        ->assertSet('templateStatus', TemplatePublicationStatus::Draft->value)
        ->assertNotified('Draft saved.')
        ->assertSee('Publish')
        ->assertDontSee('Save draft')
        ->assertDontSee('Return to draft');

    $template = Template::query()->where('name', 'Clinic Intake')->firstOrFail();

    expect($template->status)->toBe(TemplatePublicationStatus::Draft);

    $component
        ->call('saveTemplate', null, 'published')
        ->assertHasNoErrors()
        ->assertSet('templateStatus', TemplatePublicationStatus::Published->value)
        ->assertNotified('Template published.')
        ->assertSee('Return to draft')
        ->assertSee('Save changes')
        ->assertDontSee('Save draft');

    expect($template->fresh()->status)->toBe(TemplatePublicationStatus::Published);

    $component
        ->set('newTemplate_name', 'Clinic intake revised')
        ->call('saveTemplate', null, 'published')
        ->assertHasNoErrors()
        ->assertSet('templateStatus', TemplatePublicationStatus::Published->value)
        ->assertNotified('Changes saved.')
        ->assertSee('Save changes');

    expect($template->fresh()->name)->toBe('Clinic Intake Revised')
        ->and($template->fresh()->status)->toBe(TemplatePublicationStatus::Published);
});

it('shows draft and published on the template library', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Library draft',
        'desc' => null,
        'type' => 'custom',
        'status' => TemplatePublicationStatus::Draft->value,
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Library published',
        'desc' => null,
        'type' => 'custom',
        'status' => TemplatePublicationStatus::Published->value,
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->assertSee('Library draft')
        ->assertSee('Library published')
        ->assertSee('Draft')
        ->assertSee('Published');
});

it('blocks returning a filled template to draft from the builder', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Answered intake',
        'desc' => null,
        'type' => 'custom',
        'status' => TemplatePublicationStatus::Published->value,
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = $template->fields()->create([
        'label' => 'Note',
        'field_key' => 'note',
        'type' => 'text',
        'required' => true,
        'order_indx' => 1,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $user->id,
        'patient_user_id' => $patient->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => 'Filled value',
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => \App\Core\Support\EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('saveTemplate', null, 'draft')
        ->assertHasErrors(['status'])
        ->assertNotified('This template has filled answers, so it cannot return to draft. Deactivate it instead.');

    expect($template->fresh()->status)->toBe(TemplatePublicationStatus::Published);
});
