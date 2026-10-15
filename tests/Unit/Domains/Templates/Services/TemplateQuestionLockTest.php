<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Validation\ValidationException;

function questionLockTemplate(int $therapistUserId): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Question lock template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
}

function questionLockField(Template $template, string $label, int $order): TemplateField
{
    return TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => $label,
        'field_key' => str($label)->slug('_')->toString(),
        'type' => 'text',
        'required' => false,
        'order_indx' => $order,
    ]);
}

/**
 * @return array<string, mixed>
 */
function questionLockFieldPayload(TemplateField $field, string $label, bool $archived = false): array
{
    return [
        'id' => (int) $field->id,
        'label' => $label,
        'type' => 'text',
        'required' => false,
        'option_json' => null,
        'archived' => $archived,
    ];
}

function questionLockUpdate(Template $template, int $therapistUserId, array $fields): void
{
    app(TemplateService::class)->updateCustomTemplate(new UpdateCustomTemplateData(
        templateId: (int) $template->id,
        therapistId: $therapistUserId,
        name: (string) $template->name,
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: $fields,
        status: TemplatePublicationStatus::Published,
    ));
}

it('hides a deactivated question from a new assignment and keeps it read-only on the entry that answered it', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $laterCase = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = questionLockTemplate((int) $therapist->user_id);
    $locked = questionLockField($template, 'Pain note', 1);
    $open = questionLockField($template, 'Next goal', 2);
    $forms = app(FormEntryService::class);

    $entry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $forms->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $locked->id,
        value: 'Still sore',
        therapistUserId: (int) $therapist->user_id,
    ));

    questionLockUpdate($template, (int) $therapist->user_id, [
        questionLockFieldPayload($locked, 'Pain note', true),
        questionLockFieldPayload($open, 'Next goal'),
    ]);

    $filled = $forms->findWithAnswers((int) $entry->id);
    $next = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $laterCase->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $freshNext = $forms->findWithAnswers((int) $next->id);

    expect($forms->activeFields($freshNext)->pluck('label')->all())->toBe(['Next goal'])
        ->and($forms->visibleFields($freshNext)->pluck('label')->all())->toBe(['Next goal'])
        ->and($forms->visibleFields($filled)->pluck('label')->all())->toBe(['Pain note', 'Next goal'])
        ->and(array_column($forms->exportFilledEntryForAgent($filled)['answers'], 'label'))->toContain('Pain note')
        ->and(array_column($forms->draftFieldArrays($filled), 'label'))->toContain('Pain note')
        ->and(array_column($forms->exportFilledEntryForAgent($freshNext)['answers'], 'label'))->not->toContain('Pain note')
        ->and($forms->fieldIsReadOnlyOnEntry($filled, $locked->fresh()))->toBeTrue()
        ->and($forms->decodedAnswerValue($filled, $locked->fresh()))->toBe('Still sore');

    expect(fn () => $forms->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $locked->id,
        value: 'Changed',
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'This question is deactivated and is not on this form.');

    expect(fn () => $forms->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $next->id,
        templateFieldId: (int) $locked->id,
        value: 'New fill',
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'This question is deactivated and is not on this form.');
});

it('unlocks a question only after every remaining answer is gone', function (): void {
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
    $template = questionLockTemplate((int) $therapist->user_id);
    $field = questionLockField($template, 'Pain note', 1);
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

    FormAnswer::query()->where('form_entry_id', $firstEntry->id)->delete();

    $stillLocked = $templates->findWithFields((int) $template->id);

    expect($templates->answeredFieldIds($stillLocked))->toBe([(int) $field->id]);

    expect(fn () => questionLockUpdate($template, (int) $therapist->user_id, [
        questionLockFieldPayload($field, 'Renamed note'),
    ]))->toThrow(ValidationException::class);

    expect(fn () => $templates->removeFieldFromTemplate($field->fresh()))
        ->toThrow(ValidationException::class);

    FormAnswer::query()->where('form_entry_id', $secondEntry->id)->delete();

    $unlocked = $templates->findWithFields((int) $template->id);

    expect($templates->answeredFieldIds($unlocked))->toBe([]);

    questionLockUpdate($template, (int) $therapist->user_id, [
        questionLockFieldPayload($field, 'Renamed note'),
    ]);

    expect($field->fresh()->label)->toBe('Renamed note');

    questionLockUpdate($template, (int) $therapist->user_id, [
        [
            'id' => null,
            'label' => 'Replacement',
            'type' => 'text',
            'required' => false,
            'option_json' => null,
            'archived' => false,
        ],
    ]);

    expect(TemplateField::query()->where('id', $field->id)->exists())->toBeFalse()
        ->and(TemplateField::query()->where('template_id', $template->id)->pluck('label')->all())->toBe(['Replacement']);
});

it('restores a deactivated question onto the end of the form for new fills', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = questionLockTemplate((int) $therapist->user_id);
    $locked = questionLockField($template, 'Pain note', 1);
    $open = questionLockField($template, 'Next goal', 2);
    $forms = app(FormEntryService::class);

    $entry = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $forms->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $locked->id,
        value: 'Still sore',
        therapistUserId: (int) $therapist->user_id,
    ));

    questionLockUpdate($template, (int) $therapist->user_id, [
        questionLockFieldPayload($locked, 'Pain note', true),
        questionLockFieldPayload($open, 'Next goal'),
    ]);

    questionLockUpdate($template, (int) $therapist->user_id, [
        questionLockFieldPayload($open, 'Next goal'),
        questionLockFieldPayload($locked, 'Pain note'),
    ]);

    $ordered = TemplateField::query()->where('template_id', $template->id)->orderBy('order_indx')->get();
    $laterCase = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $next = $forms->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $laterCase->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($locked->fresh()->archived_at)->toBeNull()
        ->and($ordered->pluck('label')->all())->toBe(['Next goal', 'Pain note'])
        ->and($forms->activeFields($forms->findWithAnswers((int) $next->id))->pluck('label')->all())->toBe(['Next goal', 'Pain note']);
});
