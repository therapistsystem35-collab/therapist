<?php

declare(strict_types=1);

use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Database\Eloquent\Collection;

it('marks active system templates as active when not hidden', function (): void {
    $therapist = makeTherapistProfile();

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'Active system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    $flags = app(ITemplateService::class)->templateRowFlags(
        (int) $therapist->user_id,
        new Collection([$system]),
    );

    expect($flags[(int) $system->id])->toBe([
        'isActive' => true,
        'canHardDelete' => false,
    ]);
});

it('marks hidden system templates as inactive', function (): void {
    $therapist = makeTherapistProfile();

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'Hidden system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(\App\Domains\Templates\Interface\Repositories\ITemplateRepository::class)
        ->hideSystemTemplateForTherapist((int) $system->id, (int) $therapist->user_id);

    $flags = app(ITemplateService::class)->templateRowFlags(
        (int) $therapist->user_id,
        new Collection([$system]),
    );

    expect($flags[(int) $system->id])->toBe([
        'isActive' => false,
        'canHardDelete' => false,
    ]);
});

it('marks inactive custom templates as inactive', function (): void {
    $therapist = makeTherapistProfile();

    $custom = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Inactive custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => false,
    ]);

    $flags = app(ITemplateService::class)->templateRowFlags(
        (int) $therapist->user_id,
        new Collection([$custom]),
    );

    expect($flags[(int) $custom->id])->toBe([
        'isActive' => false,
        'canHardDelete' => true,
    ]);
});

it('marks unused custom templates as hard deletable', function (): void {
    $therapist = makeTherapistProfile();

    $custom = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Unused custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $flags = app(ITemplateService::class)->templateRowFlags(
        (int) $therapist->user_id,
        new Collection([$custom]),
    );

    expect($flags[(int) $custom->id])->toBe([
        'isActive' => true,
        'canHardDelete' => true,
    ]);
});

it('marks custom templates with answers as not hard deletable', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $custom = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Used custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = TemplateField::query()->create([
        'template_id' => $custom->id,
        'label' => 'Pain note',
        'field_key' => 'pain_note',
        'type' => 'text',
        'required' => true,
        'order_indx' => 1,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $custom->id,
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

    $flags = app(ITemplateService::class)->templateRowFlags(
        (int) $therapist->user_id,
        new Collection([$custom]),
    );

    expect($flags[(int) $custom->id])->toBe([
        'isActive' => true,
        'canHardDelete' => false,
    ]);
});
