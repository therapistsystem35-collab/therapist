<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Repositories\TemplateRepository;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('stores a new custom template as a draft and rejects assignment until it is published', function (): void {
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

    $draft = app(TemplateService::class)->createCustomTemplate(new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Knee intake',
        description: null,
        appliesToCase: true,
        appliesToSession: true,
        fields: [
            ['label' => 'Swelling', 'type' => 'text', 'required' => false],
        ],
    ));

    expect($draft->status)->toBe(TemplatePublicationStatus::Draft);

    $assignCase = fn () => app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $draft->id,
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
    ));
    $assignSession = fn () => app(FormEntryService::class)->assignToSession(new AssignTemplateToSessionData(
        templateId: (int) $draft->id,
        sessionId: (int) $session->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($assignCase)->toThrow(TemplateCannotBeAssignedException::class)
        ->and($assignSession)->toThrow(TemplateCannotBeAssignedException::class);

    $published = app(TemplateService::class)->updateCustomTemplate(new UpdateCustomTemplateData(
        templateId: (int) $draft->id,
        therapistId: (int) $therapist->user_id,
        name: 'Knee intake',
        description: null,
        appliesToCase: true,
        appliesToSession: true,
        fields: [[
            'id' => (int) $draft->fields->first()->id,
            'label' => 'Swelling',
            'type' => 'text',
            'required' => false,
            'option_json' => null,
        ]],
        status: TemplatePublicationStatus::Published,
    ));

    expect($published->status)->toBe(TemplatePublicationStatus::Published);

    $caseEntry = $assignCase();
    $sessionEntry = $assignSession();

    expect($caseEntry->template_id)->toBe($published->id)
        ->and($sessionEntry->template_id)->toBe($published->id);
});

it('offers published custom templates in the assign picker and leaves drafts out', function (): void {
    $therapist = makeTherapistProfile();

    app(TemplateService::class)->createCustomTemplate(new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Hidden draft',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [
            ['label' => 'Note', 'type' => 'text', 'required' => false],
        ],
    ));

    app(TemplateService::class)->createCustomTemplate(new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Ready form',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [
            ['label' => 'Note', 'type' => 'text', 'required' => false],
        ],
        status: TemplatePublicationStatus::Published,
    ));

    $names = app(TemplateRepository::class)
        ->getCustomTemplates((int) $therapist->user_id, 'case')
        ->pluck('name')
        ->all();

    expect($names)->toContain('Ready Form')
        ->and($names)->not->toContain('Hidden Draft');
});

it('refuses to unpublish a template that still has answers and still allows deactivate', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $template = app(TemplateService::class)->createCustomTemplate(new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Filled form',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [
            ['label' => 'Note', 'type' => 'text', 'required' => true],
        ],
        status: TemplatePublicationStatus::Published,
    ));

    $field = $template->fields->first();
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $therapist->user_id,
        'patient_user_id' => $patient->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => 'Filled value',
    ]);

    $update = new UpdateCustomTemplateData(
        templateId: (int) $template->id,
        therapistId: (int) $therapist->user_id,
        name: 'Filled form',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [[
            'id' => (int) $field->id,
            'label' => 'Note',
            'type' => 'text',
            'required' => true,
            'option_json' => null,
        ]],
        status: TemplatePublicationStatus::Draft,
    );

    expect(fn () => app(TemplateService::class)->updateCustomTemplate($update))
        ->toThrow(ValidationException::class);

    expect($template->fresh()->status)->toBe(TemplatePublicationStatus::Published);

    app(TemplateService::class)->deactivateTemplate($template->fresh(), (int) $therapist->user_id);

    $fresh = $template->fresh();

    expect($fresh->is_active)->toBeFalse()
        ->and($fresh->status)->toBe(TemplatePublicationStatus::Published);
});

it('reads a template created without a status as published', function (): void {
    $therapist = makeTherapistProfile();

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Already live',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    DB::table('templates')->insert([
        'user_id' => $therapist->user_id,
        'name' => 'Legacy row',
        'desc' => null,
        'type' => 'custom',
        'is_default' => false,
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($template->status)->toBe(TemplatePublicationStatus::Published)
        ->and(DB::table('templates')->where('name', 'Legacy row')->value('status'))->toBe('published')
        ->and(TemplateField::query()->where('template_id', $template->id)->count())->toBe(0);
});
