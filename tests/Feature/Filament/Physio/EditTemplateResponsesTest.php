<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\EditTemplate;
use Livewire\Livewire;

it('shows an empty responses state when the template has no case assignments', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'No responses yet template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->assertSet('builderTab', 'responses')
        ->assertSee('No responses yet');
});

it('lists case responses and opens filled answer detail', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'title' => 'Knee rehab',
    ]);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Responses list template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain note',
        'field_key' => 'pain_note',
        'type' => 'text',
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
        'value' => 'Sharp lateral pain',
    ]);

    $component = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->assertSee($patient->user?->fullName() ?? $patient->fullName())
        ->assertSee('Knee rehab')
        ->assertSee('Filled')
        ->call('openResponse', (int) $entry->id)
        ->assertSet('responseEntryId', (int) $entry->id)
        ->assertSee('Pain note')
        ->assertSee('Sharp lateral pain')
        ->call('closeResponseDetail')
        ->assertSet('responseEntryId', null);

    expect($component->instance()->responseEntries())->toHaveCount(1);
});

it('denies opening a response that belongs to another therapist', function (): void {
    $therapist = makeTherapistProfile();
    $otherTherapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $otherTherapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $otherTherapist->user_id,
        'title' => 'Other case',
    ]);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Shared looking template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $foreignEntry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $otherTherapist->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->call('openResponse', (int) $foreignEntry->id)
        ->assertSet('responseEntryId', null)
        ->assertDontSee('Other case');
});

it('opens system templates on EditTemplate in read-only questions mode with responses', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => null,
        'name' => 'Pain Assessment',
        'desc' => 'Shared system template',
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => true,
        'is_default' => true,
        'is_active' => true,
    ]);

    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain score',
        'field_key' => 'pain_score',
        'type' => 'number',
        'required' => false,
        'order_indx' => 1,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSuccessful()
        ->assertSet('questionsReadOnly', true)
        ->assertSee('Pain Assessment')
        ->assertSee('Questions')
        ->assertSee('Responses')
        ->assertSee('System template')
        ->assertDontSeeHtml('tpl-forms-header__save')
        ->call('setBuilderTab', 'responses')
        ->assertSee('No responses yet')
        ->call('saveTemplate')
        ->assertNotified();
});
