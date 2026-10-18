<?php

declare(strict_types=1);

use App\Domains\Templates\Exceptions\TemplateCannotBeDeactivatedException;
use App\Domains\Templates\Exceptions\TemplateHasAnsweredDataException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Repositories\TemplateRepository;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function makeAnsweredCustomTemplate(int $therapistUserId, int $patientUserId): Template
{
    $template = Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Answered template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Note',
        'field_key' => 'note',
        'type' => 'text',
        'required' => true,
        'order_indx' => 1,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $therapistUserId,
        'patient_user_id' => $patientUserId,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => 'Filled value',
    ]);

    return $template->fresh();
}

it('throws when deleting a custom template that has answered fields and leaves all rows intact', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = makeAnsweredCustomTemplate((int) $therapist->user_id, (int) $patient->user_id);
    $fieldIds = $template->fields->pluck('id');
    $answerIds = FormAnswer::query()
        ->whereIn('template_field_id', $fieldIds)
        ->pluck('id');

    expect(fn () => app(TemplateService::class)->deleteCustomTemplate($template))
        ->toThrow(TemplateHasAnsweredDataException::class);

    expect(DB::table('templates')->where('id', $template->id)->exists())->toBeTrue()
        ->and(DB::table('template_fields')->where('template_id', $template->id)->count())->toBe(1)
        ->and(FormAnswer::query()->whereIn('id', $answerIds)->count())->toBe(1);
});

it('deactivates an owned custom template regardless of answered data', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = makeAnsweredCustomTemplate((int) $therapist->user_id, (int) $patient->user_id);

    app(TemplateService::class)->deactivateTemplate(
        $template,
        (int) $therapist->user_id,
    );

    expect($template->fresh()->is_active)->toBeFalse()
        ->and(DB::table('templates')->where('id', $template->id)->value('is_active'))->toBeFalse();
});

it('excludes deactivated templates from picker queries but not from direct load', function () {
    $therapist = makeTherapistProfile();

    $inactive = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Inactive custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => false,
    ]);

    Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Active custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $pickerResults = app(TemplateRepository::class)
        ->getCustomTemplates((int) $therapist->user_id, 'case');

    expect($pickerResults->pluck('id'))->not->toContain($inactive->id)
        ->and($pickerResults->pluck('name'))->toContain('Active custom');

    $loaded = app(TemplateRepository::class)->findWithFields((int) $inactive->id);

    expect($loaded)->not->toBeNull()
        ->and($loaded->name)->toBe('Inactive custom');
});

it('still lists deactivated templates in the therapist library query', function () {
    $therapist = makeTherapistProfile();

    $inactive = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Inactive library item',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => false,
    ]);

    $library = app(TemplateRepository::class)->getAllCustomTemplates((int) $therapist->user_id);

    expect($library->pluck('id'))->toContain($inactive->id);
});

it('throws when deactivating a template the caller does not own and leaves is_active unchanged', function () {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();

    $template = Template::query()->create([
        'user_id' => $owner->user_id,
        'name' => 'Owned template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    expect(fn () => app(TemplateService::class)->deactivateTemplate(
        $template,
        (int) $intruder->user_id,
    ))->toThrow(TemplateCannotBeDeactivatedException::class, 'You cannot deactivate a template you do not own.');

    expect($template->fresh()->is_active)->toBeTrue();
});

it('allows a therapist to hide a shared system template without changing global is_active', function () {
    $therapist = makeTherapistProfile();

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'System intake',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(TemplateService::class)->hideSystemTemplateForTherapist(
        $system,
        (int) $therapist->user_id,
    );

    expect($system->fresh()->is_active)->toBeTrue()
        ->and(app(TemplateRepository::class)->isSystemTemplateHiddenForTherapist((int) $system->id, (int) $therapist->user_id))
        ->toBeTrue()
        ->and(app(TemplateRepository::class)->listVisibleToTherapist((int) $therapist->user_id)->pluck('id'))
        ->toContain($system->id)
        ->and(app(TemplateRepository::class)->getSystemTemplates('case', (int) $therapist->user_id)->pluck('id'))
        ->not->toContain($system->id);
});

it('forbids non-admin users from deactivating system templates globally', function () {
    $therapist = makeTherapistProfile();

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'System intake',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect(fn () => app(TemplateService::class)->deactivateTemplate(
        $system,
        (int) $therapist->user_id,
    ))->toThrow(TemplateCannotBeDeactivatedException::class, 'System templates can only be deactivated by an administrator.');

    expect($system->fresh()->is_active)->toBeTrue();
});

it('allows an admin user to deactivate system templates', function () {
    $admin = User::factory()->admin()->create();

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'System case form',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(TemplateService::class)->deactivateTemplate(
        $system,
        (int) $admin->id,
    );

    expect($system->fresh()->is_active)->toBeFalse();
});

it('activates a deactivated owned custom template', function () {
    $therapist = makeTherapistProfile();

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Reactivate me',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => false,
    ]);

    app(TemplateService::class)->activateTemplate(
        $template,
        (int) $therapist->user_id,
    );

    expect($template->fresh()->is_active)->toBeTrue()
        ->and(DB::table('templates')->where('id', $template->id)->value('is_active'))->toBeTrue();
});

it('throws when activating a template the caller does not own and leaves is_active unchanged', function () {
    $owner = makeTherapistProfile();
    $intruder = makeTherapistProfile();

    $template = Template::query()->create([
        'user_id' => $owner->user_id,
        'name' => 'Owned inactive template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => false,
    ]);

    expect(fn () => app(TemplateService::class)->activateTemplate(
        $template,
        (int) $intruder->user_id,
    ))->toThrow(TemplateCannotBeDeactivatedException::class, 'You cannot deactivate a template you do not own.');

    expect($template->fresh()->is_active)->toBeFalse();
});

it('forbids non-admin users from activating system templates', function () {
    $therapist = makeTherapistProfile();

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'System intake (inactive)',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => false,
    ]);

    expect(fn () => app(TemplateService::class)->activateTemplate(
        $system,
        (int) $therapist->user_id,
    ))->toThrow(TemplateCannotBeDeactivatedException::class, 'System templates can only be deactivated by an administrator.');

    expect($system->fresh()->is_active)->toBeFalse();
});

it('archives a field with answers while keeping form answers intact', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = makeAnsweredCustomTemplate((int) $therapist->user_id, (int) $patient->user_id);
    $field = $template->fields->first();
    $answerCount = FormAnswer::query()->where('template_field_id', $field->id)->count();

    $archived = app(TemplateService::class)->archiveField($field);

    expect($archived->archived_at)->not->toBeNull()
        ->and(TemplateField::query()->active()->where('template_id', $template->id)->count())->toBe(0)
        ->and(FormAnswer::query()->where('template_field_id', $field->id)->count())->toBe($answerCount)
        ->and($field->fresh()->answers)->toHaveCount($answerCount);
});

it('hard-deletes an unanswered field via removeFieldFromTemplate', function () {
    $therapist = makeTherapistProfile();

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Editable',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => false,
    ]);

    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Unused',
        'field_key' => 'unused',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);

    app(TemplateService::class)->removeFieldFromTemplate($field);

    expect(DB::table('template_fields')->where('id', $field->id)->exists())->toBeFalse();
});

it('refuses to delete an answered field via removeFieldFromTemplate', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = makeAnsweredCustomTemplate((int) $therapist->user_id, (int) $patient->user_id);
    $field = $template->fields->first();

    expect(fn () => app(TemplateService::class)->removeFieldFromTemplate($field))
        ->toThrow(ValidationException::class, 'This question has existing patient answers, so it cannot be deleted. Deactivate it instead.');

    expect(DB::table('template_fields')->where('id', $field->id)->exists())->toBeTrue()
        ->and($field->fresh()->archived_at)->toBeNull()
        ->and(FormAnswer::query()->where('template_field_id', $field->id)->exists())->toBeTrue();
});

it('detects answered data at repository level for templates and fields', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = makeAnsweredCustomTemplate((int) $therapist->user_id, (int) $patient->user_id);
    $field = $template->fields->first();
    $repository = app(TemplateRepository::class);

    expect($repository->templateHasAnsweredData($template))->toBeTrue()
        ->and($repository->fieldHasAnsweredData($field))->toBeTrue();

    $bare = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Bare',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    expect($repository->templateHasAnsweredData($bare))->toBeFalse();
});

it('rejects grid as a field type through domain normalization since it is seed-defined only', function () {
    $fields = [[
        'label' => 'Should not be creatable',
        'type' => 'grid',
        'required' => false,
        'options' => [],
        'scale_min' => 0,
        'scale_max' => 10,
        'scale_step' => 1,
    ]];

    expect(fn () => app(TemplateService::class)->normalizeCustomTemplateFields($fields))
        ->toThrow(ValidationException::class);
});

it('rejects a select option that exceeds the maximum length', function (): void {
    $fields = [[
        'label' => 'Side',
        'type' => 'select',
        'required' => false,
        'options' => [str_repeat('x', 256)],
        'scale_min' => 0,
        'scale_max' => 10,
        'scale_step' => 1,
    ]];

    expect(fn () => app(TemplateService::class)->normalizeCustomTemplateFields($fields))
        ->toThrow(ValidationException::class);
});

it('reports every incomplete question instead of stopping at the first', function (): void {
    $blank = static fn (string $type): array => [
        'label' => '',
        'type' => $type,
        'required' => false,
        'options' => [],
        'scale_min' => 0,
        'scale_max' => 10,
        'scale_step' => 1,
    ];

    try {
        app(TemplateService::class)->normalizeCustomTemplateFields([
            $blank('section'),
            [
                'label' => 'Pain',
                'type' => 'text',
                'required' => false,
                'options' => [],
                'scale_min' => 0,
                'scale_max' => 10,
                'scale_step' => 1,
            ],
            $blank('section'),
        ]);
        expect(false)->toBeTrue();
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys([
            'newTemplate_fields.0.label',
            'newTemplate_fields.2.label',
        ])->and($exception->errors())->not->toHaveKey('newTemplate_fields.1.label');
    }
});
