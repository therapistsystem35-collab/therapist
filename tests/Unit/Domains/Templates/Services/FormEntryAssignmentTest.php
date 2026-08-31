<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Actions\AssignTemplateToCaseAction;
use App\Domains\Templates\Actions\AssignTemplateToSessionAction;
use App\Domains\Templates\Actions\SaveFormEntryAnswerAction;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;

function makeCaseTemplate(int $therapistUserId, bool $isActive = true): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Case template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => $isActive,
    ]);
}

function makeSessionTemplate(int $therapistUserId, bool $isActive = true): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Session template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => false,
        'is_active' => $isActive,
    ]);
}

it('assigns the same case template twice as independent rows', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeCaseTemplate((int) $therapist->user_id);

    $first = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    $second = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($first->id)->not->toBe($second->id)
        ->and(app(IFormEntryService::class)->listForCase((int) $case->id))->toHaveCount(2);
});

it('assigns different templates to the same case', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $templateA = makeCaseTemplate((int) $therapist->user_id);
    $templateB = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Second case template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $templateA->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $templateB->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    $listed = app(IFormEntryService::class)->listForCase((int) $case->id);

    expect($listed)->toHaveCount(2)
        ->and($listed->pluck('template_id')->sort()->values()->all())
        ->toEqual(collect([$templateA->id, $templateB->id])->sort()->values()->all());
});

it('assigns a session template independently of case assignments', function () {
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
    $caseTemplate = makeCaseTemplate((int) $therapist->user_id);
    $sessionTemplate = makeSessionTemplate((int) $therapist->user_id);

    app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $caseTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    $sessionEntry = app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $sessionTemplate->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect(app(IFormEntryService::class)->listForCase((int) $case->id))->toHaveCount(1)
        ->and(app(IFormEntryService::class)->listForSession((int) $session->id))->toHaveCount(1)
        ->and($sessionEntry->session_id)->toBe($session->id)
        ->and($sessionEntry->injury_id)->toBeNull();
});

it('assigns and fills a dual context template independently for a case and a session', function () {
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
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Case and session template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => true,
        'is_default' => false,
        'is_active' => true,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Clinical note',
        'field_key' => 'clinical_note',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);

    $caseEntry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $sessionEntry = app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $caseEntry->id,
        templateFieldId: (int) $field->id,
        value: 'Case answer',
        therapistUserId: (int) $therapist->user_id,
    ));
    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $sessionEntry->id,
        templateFieldId: (int) $field->id,
        value: 'Session answer',
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($caseEntry->id)->not->toBe($sessionEntry->id)
        ->and(FormEntry::query()->where('template_id', $template->id)->count())->toBe(2)
        ->and(FormEntry::query()->where('injury_id', $case->id)->whereNull('session_id')->sole()->id)->toBe($caseEntry->id)
        ->and(FormEntry::query()->where('session_id', $session->id)->whereNull('injury_id')->sole()->id)->toBe($sessionEntry->id)
        ->and(FormAnswer::query()->where('form_entry_id', $caseEntry->id)->sole()->value)->toBe('Case answer')
        ->and(FormAnswer::query()->where('form_entry_id', $sessionEntry->id)->sole()->value)->toBe('Session answer');
});

it('rejects assigning an inactive template while keeping existing rows loadable by id', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeCaseTemplate((int) $therapist->user_id, isActive: true);

    $existing = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    $template->update(['is_active' => false]);

    expect(fn () => app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Inactive templates cannot be assigned.');

    expect(app(IFormEntryService::class)->findWithAnswers((int) $existing->id)?->id)->toBe($existing->id);
});

it('rejects assigning a session-only template to a case', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $sessionTemplate = makeSessionTemplate((int) $therapist->user_id);

    expect(fn () => app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $sessionTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Template cannot be assigned to a case target.');
});

it('rejects assigning a case-only template to a session', function () {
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
    $caseTemplate = makeCaseTemplate((int) $therapist->user_id);

    expect(fn () => app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $caseTemplate->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Template cannot be assigned to a session target.');
});

it('refuses to create a row with both injury_id and session_id set', function () {
    expect(fn () => app(IFormEntryRepository::class)->createAssignment([
        'template_id' => 1,
        'injury_id' => 1,
        'session_id' => 2,
        'patient_user_id' => 3,
        'therapist_id' => 4,
        'assigned_at' => now(),
        'filled_at' => null,
    ]))->toThrow(TemplateCannotBeAssignedException::class, 'A form entry cannot be linked to both a case and a session.');
});

it('populates patient_user_id and therapist_id when assigning to a case', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeCaseTemplate((int) $therapist->user_id);

    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($entry->patient_user_id)->toBe($patient->user_id)
        ->and($entry->therapist_id)->toBe($therapist->user_id)
        ->and($entry->assigned_at)->not->toBeNull()
        ->and($entry->filled_at)->toBeNull();
});

it('populates patient_user_id and therapist_id when assigning to a session', function () {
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
    $template = makeSessionTemplate((int) $therapist->user_id);

    $entry = app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($entry->patient_user_id)->toBe($patient->user_id)
        ->and($entry->therapist_id)->toBe($therapist->user_id)
        ->and($entry->assigned_at)->not->toBeNull()
        ->and($entry->filled_at)->toBeNull();
});

it('rejects case assignment when the acting therapist does not own the case', function () {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();
    $patient = makePatient((int) $owner->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $owner->user_id,
    ]);
    $template = makeCaseTemplate((int) $intruder->user_id);

    expect(fn () => app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $intruder->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'You cannot assign a template to a case you do not own.');
});

it('rejects session assignment when the acting therapist does not own the session', function () {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();
    $patient = makePatient((int) $owner->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $owner->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $owner->user_id,
    ]);
    $template = makeSessionTemplate((int) $intruder->user_id);

    expect(fn () => app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $intruder->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'You cannot assign a template to a session you do not own.');
});

it('rejects case assignment when the template belongs to another therapist', function () {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();
    $patient = makePatient((int) $intruder->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $intruder->user_id,
    ]);
    $template = makeCaseTemplate((int) $owner->user_id);

    expect(fn () => app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $intruder->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Template not found.');
});

it('rejects session assignment when the template belongs to another therapist', function () {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();
    $patient = makePatient((int) $intruder->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $intruder->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $intruder->user_id,
    ]);
    $template = makeSessionTemplate((int) $owner->user_id);

    expect(fn () => app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $intruder->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Template not found.');
});

it('rejects case assignment when the therapist has hidden a shared system template', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'Hidden system template',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(\App\Domains\Templates\Interface\Repositories\ITemplateRepository::class)
        ->hideSystemTemplateForTherapist((int) $system->id, (int) $therapist->user_id);

    expect(fn () => app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $system->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Inactive templates cannot be assigned.');
});

it('rejects session assignment when the therapist has hidden a shared system template', function () {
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
    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'Hidden session system template',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(\App\Domains\Templates\Interface\Repositories\ITemplateRepository::class)
        ->hideSystemTemplateForTherapist((int) $system->id, (int) $therapist->user_id);

    expect(fn () => app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $system->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'Inactive templates cannot be assigned.');
});

it('exposes form entries through the workout session relation', function () {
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
    $template = makeSessionTemplate((int) $therapist->user_id);

    $entry = app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($session->fresh()->formEntries->pluck('id'))->toContain($entry->id);
});
