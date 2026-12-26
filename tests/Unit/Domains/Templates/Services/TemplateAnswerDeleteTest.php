<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;

function answerDeleteTemplate(int $therapistUserId, bool $allowsRepeat = true): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Answer delete template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => true,
        'is_default' => false,
        'is_active' => true,
        'allows_repeat' => $allowsRepeat,
    ]);
}

function answerDeleteField(Template $template, string $label, int $order): TemplateField
{
    return TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => $label,
        'field_key' => str($label)->slug('_')->toString().'_'.$order,
        'type' => 'text',
        'required' => false,
        'order_indx' => $order,
    ]);
}

it('deletes one answer and leaves the other answers on that response', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = answerDeleteTemplate((int) $therapist->user_id);
    $first = answerDeleteField($template, 'Question one', 1);
    $second = answerDeleteField($template, 'Question two', 2);
    $third = answerDeleteField($template, 'Question three', 3);
    $forms = app(FormEntryService::class);
    $entry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    foreach ([[$first, 'One'], [$second, 'Two'], [$third, 'Three']] as [$field, $value]) {
        $forms->saveAnswer(new SaveFormEntryAnswerData(
            formEntryId: (int) $entry->id,
            templateFieldId: (int) $field->id,
            value: $value,
            therapistUserId: (int) $therapist->user_id,
        ));
    }

    $forms->deleteAnswer((int) $entry->id, (int) $second->id, (int) $therapist->user_id);

    $remaining = FormAnswer::query()
        ->where('form_entry_id', $entry->id)
        ->get()
        ->mapWithKeys(static fn (FormAnswer $answer): array => [(int) $answer->template_field_id => $answer->value]);

    expect($remaining->all())->toBe([
        (int) $first->id => 'One',
        (int) $third->id => 'Three',
    ])
        ->and($entry->fresh()->filled_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'template.answer.deleted')->where('entity_id', $entry->id)->exists())->toBeTrue();
});

it('unlocks a question only after every entry has lost that answer', function (): void {
    $therapist = makeTherapistProfile();
    $firstPatient = makePatient((int) $therapist->user_id);
    $secondPatient = makePatient((int) $therapist->user_id);
    $firstCase = Injury::factory()->create([
        'user_id' => $firstPatient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $secondCase = Injury::factory()->create([
        'user_id' => $secondPatient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = answerDeleteTemplate((int) $therapist->user_id);
    $field = answerDeleteField($template, 'Shared question', 1);
    $forms = app(FormEntryService::class);
    $templates = app(TemplateService::class);
    $firstEntry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $firstCase->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $secondEntry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $secondCase->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $forms->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $firstEntry->id,
        templateFieldId: (int) $field->id,
        value: 'First',
        therapistUserId: (int) $therapist->user_id,
    ));
    $forms->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $secondEntry->id,
        templateFieldId: (int) $field->id,
        value: 'Second',
        therapistUserId: (int) $therapist->user_id,
    ));

    $forms->deleteAnswer((int) $firstEntry->id, (int) $field->id, (int) $therapist->user_id);

    expect($templates->answeredFieldIds($templates->findWithFields((int) $template->id)))->toBe([(int) $field->id]);

    $forms->deleteResponse((int) $secondEntry->id, (int) $therapist->user_id);

    expect(FormEntry::query()->whereKey($secondEntry->id)->exists())->toBeFalse()
        ->and(FormAnswer::query()->where('form_entry_id', $secondEntry->id)->exists())->toBeFalse()
        ->and($templates->answeredFieldIds($templates->findWithFields((int) $template->id)))->toBe([])
        ->and(AuditLog::query()->where('action', 'template.response.deleted')->where('entity_id', $secondEntry->id)->exists())->toBeTrue();
});

it('blocks a second assignment when repeat is off and allows one after the response is deleted', function (): void {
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
    $template = answerDeleteTemplate((int) $therapist->user_id, false);
    $forms = app(FormEntryService::class);

    $caseEntry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $sessionEntry = $forms->assignToSession(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect(fn () => $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class, 'This template is already assigned here. Delete that response before assigning it again.');

    expect(fn () => $forms->assignToSession(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(TemplateCannotBeAssignedException::class);

    $forms->deleteResponse((int) $caseEntry->id, (int) $therapist->user_id);
    $forms->deleteResponse((int) $sessionEntry->id, (int) $therapist->user_id);

    $again = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $sessionAgain = $forms->assignToSession(new AssignTemplateToSessionData(
        templateId: (int) $template->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($again->id)->not->toBe($caseEntry->id)
        ->and($sessionAgain->id)->not->toBe($sessionEntry->id);
});

it('deletes an unfilled template assigned to a case', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = answerDeleteTemplate((int) $therapist->user_id);
    answerDeleteField($template, 'Question one', 1);
    $forms = app(FormEntryService::class);
    $entry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    $forms->deleteResponse((int) $entry->id, (int) $therapist->user_id);

    expect(FormEntry::query()->whereKey($entry->id)->exists())->toBeFalse();
});
