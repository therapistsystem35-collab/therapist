<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionAssignedTemplates;
use Livewire\Livewire;

function sessionFillTemplate(int $therapistUserId, string $level = 'session'): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => ucfirst($level).' template '.fake()->unique()->word(),
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => $level === 'case',
        'applies_to_session' => $level === 'session',
        'is_default' => false,
        'is_active' => true,
    ]);
}

function sessionFillLivewire(Injury $case, $patient, WorkoutSession $session, User $user)
{
    return Livewire::actingAs($user)->test(SessionAssignedTemplates::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ]);
}

it('assigns fills and reloads a session template entry', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = sessionFillTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Response',
        'field_key' => 'response',
        'type' => 'select',
        'required' => true,
        'order_indx' => 1,
        'option_json' => ['options' => ['Improved', 'Same', 'Worse']],
    ]);

    $user = User::query()->findOrFail($therapist->user_id);
    $component = sessionFillLivewire($case, $patient, $session, $user);
    $component->set('assignPickerTemplateId', $template->id)
        ->call('assignSelectedTemplate')
        ->assertDispatched('assign-template-succeeded', context: 'session');

    $entry = FormEntry::query()->where('session_id', $session->id)->sole();

    $component->call('openFillTemplateModal', (int) $entry->id)
        ->assertSeeHtml('tpl-fillout-body')
        ->set('fillAnswers.'.$field->id, 'Improved')
        ->assertSet('fillIsDirty', true)
        ->call('saveFillTemplateAnswers')
        ->assertSet('fillIsDirty', false)
        ->call('openFillTemplateModal', (int) $entry->id);

    expect(FormAnswer::query()->where('form_entry_id', $entry->id)->value('value'))->toBe('Improved');
});

it('only offers session-level templates in the assign picker', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $sessionTemplate = sessionFillTemplate((int) $therapist->user_id, 'session');
    $caseTemplate = sessionFillTemplate((int) $therapist->user_id, 'case');

    $user = User::query()->findOrFail($therapist->user_id);
    $component = sessionFillLivewire($case, $patient, $session, $user);
    $component->call('openAssignTemplateModal');

    $pickerIds = $component->get('assignPickerTemplateIds');

    expect($pickerIds)->toContain((int) $sessionTemplate->id)
        ->not->toContain((int) $caseTemplate->id);
});

it('blocks assign and fill on a session whose parent case is closed', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = sessionFillTemplate((int) $therapist->user_id);

    $user = User::query()->findOrFail($therapist->user_id);
    $component = sessionFillLivewire($case, $patient, $session, $user);
    $component->call('openAssignTemplateModal')
        ->set('assignPickerTemplateId', $template->id)
        ->call('assignSelectedTemplate')
        ->assertNotified();

    expect(FormEntry::query()->where('session_id', $session->id)->count())->toBe(0);

    $component->call('openFillTemplateModal', 999999)
        ->call('persistFillAnswer', 1, 'blocked');

    expect(FormEntry::query()->where('session_id', $session->id)->count())->toBe(0);
});

it('accepts duplicate not-yet-filled entries from repeated assign clicks', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = sessionFillTemplate((int) $therapist->user_id);

    $user = User::query()->findOrFail($therapist->user_id);
    $component = sessionFillLivewire($case, $patient, $session, $user);
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');

    $entries = FormEntry::query()->where('session_id', $session->id)->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->every(fn (FormEntry $entry): bool => $entry->filled_at === null))->toBeTrue();
});

it('unassigns a session template entry without deleting the template definition', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = sessionFillTemplate((int) $therapist->user_id);

    $user = User::query()->findOrFail($therapist->user_id);
    $component = sessionFillLivewire($case, $patient, $session, $user);
    $component->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $entry = FormEntry::query()->where('session_id', $session->id)->sole();

    $component->call('confirmRemoveAssignedTemplate', (int) $entry->id)
        ->assertSet('removeAssignedTemplateEntryId', (int) $entry->id)
        ->call('removeAssignedTemplate')
        ->assertSet('removeAssignedTemplateEntryId', null);

    expect($entry->fresh()->isActive())->toBeFalse()
        ->and(Template::query()->whereKey($template->id)->exists())->toBeTrue()
        ->and(FormEntry::query()->where('session_id', $session->id)->where('is_active', true)->count())->toBe(0);
});
