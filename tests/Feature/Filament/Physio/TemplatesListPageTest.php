<?php

declare(strict_types=1);

use App\Domains\Templates\Actions\CreateFormEntryAction;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\TemplatesList;
use Livewire\Livewire;

it('renders the physio templates list with real visible templates and no dummy catalog entries', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    Template::query()->create([
        'user_id' => null,
        'name' => 'Shared Session Intake',
        'desc' => 'Shared system template',
        'type' => 'system',
        'level' => 'session',
        'is_default' => true,
        'is_active' => true,
    ]);

    Template::query()->create([
        'user_id' => $user->id,
        'name' => 'My Knee Follow-up',
        'desc' => 'Custom therapist template',
        'type' => 'custom',
        'level' => 'case',
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(TemplatesList::class)
        ->assertSuccessful()
        ->assertSee('Search templates')
        ->assertSee('x-model="search"', false)
        ->assertSee('Shared Session Intake')
        ->assertSee('My Knee Follow-up')
        ->assertDontSee('Patient intake')
        ->assertDontSee('Pain assessment (VAS)')
        ->assertDontSee('Discharge summary');
});

it('returns physio templates over HTTP', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $this->actingAs($user)
        ->get('/physio-dashboard/templates')
        ->assertOk()
        ->assertSee('Templates', false)
        ->assertSee('Create template', false);
});

it('hard deletes an unused custom template from the consolidated list action', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Delete me',
        'desc' => null,
        'type' => 'custom',
        'level' => 'case',
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->call('confirmTemplateAction', $template->id)
        ->call('performTemplateAction');

    expect(Template::query()->whereKey($template->id)->exists())->toBeFalse();
});

it('deactivates a used custom template from the consolidated list action', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Used template',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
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

    app(CreateFormEntryAction::class)->execute(new CreateFormEntryData(
        templateId: (int) $template->id,
        therapistId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        injuryId: null,
        sessionId: null,
        answers: [(int) $field->id => 'Filled value'],
    ));

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->call('confirmTemplateAction', $template->id)
        ->call('performTemplateAction');

    expect($template->fresh()->is_active)->toBeFalse()
        ->and(FormAnswer::query()->where('template_field_id', $field->id)->exists())->toBeTrue();
});
