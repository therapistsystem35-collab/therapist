<?php

declare(strict_types=1);

use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Support\Facades\DB;

it('creates a custom template with fields', function () {
    $therapist = makeTherapistProfile();

    $data = new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Knee intake',
        description: 'Post-op checklist',
        appliesToCase: true,
        appliesToSession: false,
        fields: [
            ['label' => 'Swelling', 'type' => 'select', 'required' => true, 'options' => ['Low', 'High']],
            ['label' => 'Comments', 'type' => 'textarea', 'required' => false],
        ],
    );

    $template = app(TemplateService::class)->createCustomTemplate($data);

    expect($template)->toBeInstanceOf(Template::class)
        ->and($template->type)->toBe(TemplateType::Custom)
        ->and($template->status)->toBe(TemplatePublicationStatus::Draft)
        ->and($template->user_id)->toBe($therapist->user_id)
        ->and($template->applies_to_case)->toBeTrue()
        ->and($template->applies_to_session)->toBeFalse()
        ->and($template->fields)->toHaveCount(2)
        ->and($template->fields->first()->order_indx)->toBe(1);
});

it('persists template and template_fields rows', function () {
    $therapist = makeTherapistProfile();

    $data = new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'session log',
        description: null,
        appliesToCase: false,
        appliesToSession: true,
        fields: [
            ['label' => 'Reps completed', 'type' => 'number', 'required' => true],
        ],
    );

    $template = app(TemplateService::class)->createCustomTemplate($data);

    expect(DB::table('templates')->where('id', $template->id)->value('name'))->toBe('Session Log')
        ->and(DB::table('template_fields')->where('template_id', $template->id)->count())->toBe(1);
});

it('returns a Template model with eager-loaded fields', function () {
    $therapist = makeTherapistProfile();

    $data = new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Empty fields',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [],
    );

    $result = app(TemplateService::class)->createCustomTemplate($data);

    expect($result)->toBeInstanceOf(Template::class)
        ->and($result->relationLoaded('fields'))->toBeTrue();
});

it('generates unique field keys when multiple fields share the same label', function () {
    $therapist = makeTherapistProfile();

    $data = new CreateCustomTemplateData(
        therapistId: (int) $therapist->user_id,
        name: 'Duplicate labels',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [
            ['label' => 'x', 'type' => 'text', 'required' => false],
            ['label' => 'x', 'type' => 'section', 'required' => false],
            ['label' => 'x', 'type' => 'textarea', 'required' => false],
        ],
    );

    $template = app(TemplateService::class)->createCustomTemplate($data);

    $fieldKeys = $template->fresh('fields')
        ->fields
        ->sortBy('order_indx')
        ->pluck('field_key')
        ->values()
        ->all();

    expect($fieldKeys)->toBe(['x', 'x_2', 'x_3']);
});
