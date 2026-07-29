<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Actions\CreateFormEntryAction;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Support\Facades\DB;
use LogicException;

it('creates a patient-level form entry with answers', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Patient form',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Chief complaint',
        'field_key' => 'chief_complaint',
        'type' => 'text',
        'required' => true,
        'order_indx' => 1,
    ]);

    $data = new CreateFormEntryData(
        templateId: (int) $template->id,
        therapistId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        injuryId: null,
        sessionId: null,
        answers: [(int) $field->id => 'Knee pain'],
    );

    $entry = app(CreateFormEntryAction::class)->execute($data);

    expect($entry)->toBeInstanceOf(FormEntry::class)
        ->and($entry->patient_user_id)->toBe($patient->user_id)
        ->and($entry->answers)->toHaveCount(1)
        ->and($entry->answers->first()->value)->toBe('Knee pain');
});

it('persists form entry and answers in the database', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Persist test',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Score',
        'field_key' => 'score',
        'type' => 'number',
        'required' => false,
        'order_indx' => 1,
    ]);

    $data = new CreateFormEntryData(
        templateId: (int) $template->id,
        therapistId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        injuryId: null,
        sessionId: null,
        answers: [(int) $field->id => '7'],
    );

    $entry = app(CreateFormEntryAction::class)->execute($data);

    expect(DB::table('form_entries')->where('id', $entry->id)->exists())->toBeTrue()
        ->and(FormAnswer::query()->where('form_entry_id', $entry->id)->count())->toBe(1);
});

it('returns a FormEntry model instance', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Return type',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);

    $data = new CreateFormEntryData(
        templateId: (int) $template->id,
        therapistId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        injuryId: null,
        sessionId: null,
        answers: [],
    );

    expect(app(CreateFormEntryAction::class)->execute($data))->toBeInstanceOf(FormEntry::class);
});

it('rejects case or session scoped entries through createEntry', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $data = new CreateFormEntryData(
        templateId: 1,
        therapistId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        injuryId: 99,
        sessionId: null,
        answers: [],
    );

    expect(fn () => app(CreateFormEntryAction::class)->execute($data))
        ->toThrow(LogicException::class);
});
