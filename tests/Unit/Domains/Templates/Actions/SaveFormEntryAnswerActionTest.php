<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Actions\AssignTemplateToCaseAction;
use App\Domains\Templates\Actions\SaveFormEntryAnswerAction;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use LogicException;

function makeSaveAnswerCaseTemplate(int $therapistUserId): Template
{
    return Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Save answer template',
        'desc' => null,
        'type' => 'custom',
        'level' => 'case',
        'is_default' => false,
        'is_active' => true,
    ]);
}

it('rejects createEntry when injury_id or session_id is set', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    expect(fn () => app(FormEntryService::class)->createEntry(new CreateFormEntryData(
        templateId: 1,
        therapistId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        injuryId: 10,
        sessionId: null,
        answers: [],
    )))->toThrow(LogicException::class);
});

it('sets filled_at on the first saved answer for an assigned entry', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeSaveAnswerCaseTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Note',
        'field_key' => 'note',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);

    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($entry->filled_at)->toBeNull();

    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: 'Saved once',
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($entry->fresh()->filled_at)->not->toBeNull();
});

it('rejects non-numeric values for number fields', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeSaveAnswerCaseTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Score',
        'field_key' => 'score',
        'type' => 'number',
        'required' => false,
        'order_indx' => 1,
    ]);
    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect(fn () => app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: 'not-a-number',
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(FormEntryAnswerCannotBeSavedException::class, '"Score" must be a number.');
});

it('rejects saves for archived fields', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeSaveAnswerCaseTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Archived',
        'field_key' => 'archived',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
        'archived_at' => now(),
    ]);
    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect(fn () => app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: 'blocked',
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'This field is no longer editable.');
});

it('normalizes wrapped and flat select option_json shapes', function (): void {
    $service = app(FormEntryService::class);

    $wrapped = TemplateField::query()->make([
        'option_json' => ['options' => ['Improved', 'Same']],
    ]);
    $flat = TemplateField::query()->make([
        'option_json' => ['Daily', 'Rarely'],
    ]);

    expect($service->normalizeSelectOptions($wrapped))->toBe(['Improved', 'Same'])
        ->and($service->normalizeSelectOptions($flat))->toBe(['Daily', 'Rarely']);
});

it('updates encrypted answer values on repeated saves', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeSaveAnswerCaseTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Note',
        'field_key' => 'note',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);
    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    $action = app(SaveFormEntryAnswerAction::class);
    $action->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: 'first',
        therapistUserId: (int) $therapist->user_id,
    ));
    $action->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: 'second',
        therapistUserId: (int) $therapist->user_id,
    ));

    $answer = FormAnswer::query()->where('form_entry_id', $entry->id)->firstOrFail();

    expect($answer->fresh()->value)->toBe('second');
    assertRawColumnEncrypted('form_answers', (int) $answer->id, 'value', 'second');
});

it('rejects invalid multiselect json payloads', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeSaveAnswerCaseTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Symptoms',
        'field_key' => 'symptoms',
        'type' => 'multiselect',
        'required' => true,
        'option_json' => ['options' => ['Swelling', 'Stiffness']],
        'order_indx' => 1,
    ]);
    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect(fn () => app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: '["Swelling","Invalid"]',
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'invalid option');
});

it('rejects saves for section fields', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = makeSaveAnswerCaseTemplate((int) $therapist->user_id);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Section',
        'field_key' => 'section',
        'type' => 'section',
        'required' => false,
        'order_indx' => 1,
    ]);
    $entry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $template->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect(fn () => app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $entry->id,
        templateFieldId: (int) $field->id,
        value: 'ignored',
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'cannot be saved');
});

it('decodes multiselect json values for round-trip use', function (): void {
    $service = app(FormEntryService::class);

    expect($service->decodeMultiselectValue('["A","B"]'))->toBe(['A', 'B'])
        ->and($service->decodeMultiselectValue('[]'))->toBe([]);
});
