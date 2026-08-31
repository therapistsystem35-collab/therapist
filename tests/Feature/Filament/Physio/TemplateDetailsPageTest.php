<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Filament\Physio\Templates\TemplateDetails;
use Livewire\Livewire;

it('shows zero usage count in the overview when the template is not assigned to any case', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Unused template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->assertSuccessful()
        ->assertSee('Times used')
        ->assertSeeHtml('<dd>0</dd>')
        ->assertDontSee('Case usage')
        ->assertDontSee('Not used on any case yet');
});

it('shows assigned case usage count in the overview without rendering the case usage list', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create(['title' => 'Knee rehab']);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Assigned template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->assertSuccessful()
        ->assertSee('Times used')
        ->assertSeeHtml('<dd>1</dd>')
        ->assertDontSee('Case usage')
        ->assertDontSee('Knee rehab')
        ->assertDontSee('Not yet filled')
        ->call('toggleCaseUsageActive', $entry->id);

    expect($entry->fresh()->isActive())->toBeFalse()
        ->and($template->fresh()->isActive())->toBeTrue();
});

it('toggles the template-level active status from the details page for an owned custom template', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Toggle from details',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->call('toggleTemplateActive');

    expect($template->fresh()->isActive())->toBeFalse();
});

it('deactivates a shared system template from the details page without removing it from the library', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'ROM & Strength Assessment',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $system->id)])
        ->test(TemplateDetails::class)
        ->call('toggleTemplateActive');

    expect($system->fresh()->isActive())->toBeTrue()
        ->and(app(\App\Domains\Templates\Interface\Services\ITemplateService::class)
            ->isActiveForTherapist($system, (int) $therapist->user_id))
        ->toBeFalse();
});

it('reactivates a deactivated shared system template from the details page', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'ROM & Strength Assessment',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(\App\Domains\Templates\Interface\Repositories\ITemplateRepository::class)
        ->hideSystemTemplateForTherapist((int) $system->id, (int) $therapist->user_id);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $system->id)])
        ->test(TemplateDetails::class)
        ->call('toggleTemplateActive');

    expect(app(\App\Domains\Templates\Interface\Services\ITemplateService::class)
        ->isActiveForTherapist($system, (int) $therapist->user_id))
        ->toBeTrue();
});

it('shows overview and the form preview on the details page', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Tabbed template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->assertSuccessful()
        ->assertDontSeeHtml('role="tablist"')
        ->assertSeeHtml('template-details-shell')
        ->assertSeeHtml('template-details-sidebar')
        ->assertSee('Questions')
        ->assertSee('Owner')
        ->assertSee('My custom template')
        ->assertSee('Times used')
        ->assertSee('Read-only preview — answers are not collected here.')
        ->assertSee('Delete');
});

it('renders native form controls in the preview heading without SurveyJS', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Follow-up intake',
        'desc' => 'Weekly check-in questions.',
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    \App\Domains\Templates\Models\TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'How are you feeling?',
        'field_key' => 'feeling',
        'type' => 'text',
        'required' => false,
        'option_json' => null,
        'order_indx' => 1,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->assertSuccessful()
        ->assertSeeHtml('template-preview-heading')
        ->assertSeeHtml('template-preview-heading__inner')
        ->assertSeeHtml('template-preview-heading__title')
        ->assertSeeHtml('template-preview-fields')
        ->assertSeeHtml('template-preview-q')
        ->assertSeeHtml('tpl-fillout-type-badge')
        ->assertSeeHtml('tpl-fillout-body')
        ->assertSeeHtml('tpl-fillout-input')
        ->assertDontSee('template-survey-details-host', false)
        ->assertSee('Form preview')
        ->assertSee('1 question')
        ->assertSee('Follow-up intake')
        ->assertSee('Weekly check-in questions.')
        ->assertSee('How are you feeling?')
        ->assertSee('Text');
});

it('deletes an unused custom template from the details page and redirects to the library', function (): void {
    $therapist = makeTherapistProfile();
    $user = \App\Domains\Users\Models\User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Delete from details',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->call('deleteTemplate')
        ->assertRedirect(\App\Filament\Physio\Pages\TemplatesList::getUrl(panel: 'physio'));

    expect(Template::query()->whereKey($template->id)->exists())->toBeFalse();
});
